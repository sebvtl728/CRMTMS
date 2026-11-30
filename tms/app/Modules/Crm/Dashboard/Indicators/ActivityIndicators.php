<?php

namespace App\Modules\Crm\Dashboard\Indicators;

use App\Modules\Core\References\ReferenceItem;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Core\Users\User;
use App\Modules\Crm\Activities\Activity;
use App\Modules\Crm\Activities\TodoQuery;
use App\Modules\Crm\Dashboard\DashboardFilters;
use App\Modules\Crm\Dashboard\Indicator;
use App\Modules\Crm\Dashboard\IndicatorValue;
use App\Modules\Crm\Dashboard\Sources;
use App\Modules\Crm\Permissions;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * « Appels et RDV » (lot 1e): calls done (types meta.planning = call, by
 * done_at), meetings fixed (types meta.planning = meeting, by created_at,
 * like ActivityStats) and the response rate (calls done whose result is
 * meta.reached / calls done; null without any « joint » result).
 * Also: actions to do (not done, due before the end of the period: overdue
 * included), meetings done (meeting types, by done_at) and follow-ups to
 * come (not done, not a meeting, due from tomorrow to the end of the
 * period), on live fiches and opportunities like « À faire »; on the month
 * tab only, actions done (any type, by done_at).
 */
final class ActivityIndicators extends BaseIndicator
{
    private const TZ = 'Europe/Paris';

    private const MONTH_SUFFIX = '_month';

    /** @return list<self> */
    public static function all(): array
    {
        return [
            new self('crm.calls', Indicator::WEEK, 'Appels faits', 'Actions de type appel faites dans la période', Permissions::ACTIVITIES_VIEW),
            new self('crm.meetings', Indicator::WEEK, 'Rendez-vous fixés', 'Rendez-vous créés dans la période', Permissions::ACTIVITIES_VIEW),
            new self('crm.response_rate', Indicator::WEEK, 'Taux de réponse', 'Appels faits avec un résultat « joint » / appels faits', Permissions::ACTIVITIES_VIEW),
            ...self::actions(Indicator::WEEK, ''),
            ...self::actions(Indicator::MONTH, self::MONTH_SUFFIX),
        ];
    }

    /**
     * Actions to do, meetings done and follow-ups to come, on a tab (the
     * month copies carry a key suffix: one key per card in the registry).
     *
     * @return list<self>
     */
    private static function actions(string $tab, string $suffix): array
    {
        return [
            new self('crm.todo'.$suffix, $tab, 'Actions à faire', 'Actions non faites en retard ou prévues dans la période', Permissions::ACTIVITIES_VIEW),
            ...($tab === Indicator::MONTH ? [new self('crm.actions_done'.$suffix, $tab, 'Actions faites', 'Actions réalisées dans la période, tous types', Permissions::ACTIVITIES_VIEW)] : []),
            new self('crm.meetings_done'.$suffix, $tab, 'Rendez-vous faits', 'Rendez-vous réalisés dans la période', Permissions::ACTIVITIES_VIEW),
            new self('crm.follow_ups'.$suffix, $tab, 'Suivis à venir', 'Relances non faites (hors rendez-vous) prévues de demain à la fin de la période', Permissions::ACTIVITIES_VIEW),
        ];
    }

    public function value(DashboardFilters $f, User $user): IndicatorValue
    {
        $types = fn (string $kind) => self::typeIds($kind);
        $calls = self::calls($f, $user);

        $open = fn () => TodoQuery::onLiveFiches(Sources::activities($f, $user))->whereNull('activities.done_at')->whereNotNull('activities.due_at');

        return match ($this->kind()) {
            'crm.todo' => new IndicatorValue($open()->where('activities.due_at', '<=', $f->end())->count(), IndicatorValue::COUNT),
            'crm.actions_done' => new IndicatorValue(self::done($f, $user, false)->count(), IndicatorValue::COUNT),
            'crm.meetings_done' => new IndicatorValue(self::done($f, $user, true)->count(), IndicatorValue::COUNT),
            'crm.follow_ups' => new IndicatorValue($open()->whereNotIn('activities.type_id', $types('meeting'))
                ->whereBetween('activities.due_at', [max($f->start(), CarbonImmutable::now()->setTimezone(self::TZ)->addDay()->startOfDay()), $f->end()])->count(), IndicatorValue::COUNT),
            'crm.meetings' => new IndicatorValue(self::fixed($f, $user)->count(), IndicatorValue::COUNT),
            'crm.response_rate' => $this->responseRate($calls),
            default => new IndicatorValue($calls->count(), IndicatorValue::COUNT),
        };
    }

    public function detailUrl(DashboardFilters $f): ?string
    {
        return match ($this->kind()) {
            'crm.todo', 'crm.follow_ups' => '/crm/todo',
            'crm.calls' => self::doneUrl($f, 'calls'),
            'crm.meetings' => self::doneUrl($f, 'fixed'),
            'crm.actions_done' => self::doneUrl($f, 'done'),
            'crm.meetings_done' => self::doneUrl($f, 'meetings'),
            default => null,
        };
    }

    /**
     * Actions done in the period (meetings only: types meta.planning =
     * meeting), on live fiches: the source of the « Actions faites » and
     * « Rendez-vous faits » cards and of their detail list.
     *
     * @return Builder<Activity>
     */
    public static function done(DashboardFilters $f, User $user, bool $meetingsOnly): Builder
    {
        return TodoQuery::onLiveFiches(Sources::activities($f, $user))
            ->when($meetingsOnly, fn (Builder $q) => $q->whereIn('activities.type_id', self::typeIds('meeting')))
            ->whereBetween('activities.done_at', [$f->start(), $f->end()]);
    }

    /**
     * Calls done in the period (types meta.planning = call, by done_at): the
     * source of the « Appels faits » card and of its detail list.
     *
     * @return Builder<Activity>
     */
    public static function calls(DashboardFilters $f, User $user): Builder
    {
        return Sources::activities($f, $user)->whereIn('activities.type_id', self::typeIds('call'))
            ->whereBetween('activities.done_at', [$f->start(), $f->end()]);
    }

    /**
     * Meetings fixed in the period (types meta.planning = meeting, by
     * created_at): the source of the « Rendez-vous fixés » card and of its
     * detail list.
     *
     * @return Builder<Activity>
     */
    public static function fixed(DashboardFilters $f, User $user): Builder
    {
        return Sources::activities($f, $user)->whereIn('activities.type_id', self::typeIds('meeting'))
            ->whereBetween('activities.created_at', [$f->start(), $f->end()]);
    }

    /**
     * Ids of the action types of a planning kind (meta.planning), trashed ones included.
     *
     * @return list<string>
     */
    private static function typeIds(string $kind): array
    {
        return ReferenceItem::withTrashed()->where('list', ReferenceList::ActionType)->where('meta->planning', $kind)->pluck('id')->all();
    }

    /** The detail list of the actions of a card (done, meetings, calls, fixed), with the dashboard filters. */
    private static function doneUrl(DashboardFilters $f, string $kind): string
    {
        $filters = $f->toArray();

        return '/crm/dashboards/actions?'.http_build_query(array_filter([
            'kind' => $kind, 'tab' => $filters['tab'], 'preset' => $filters['preset'],
            'from' => $f->preset === 'custom' ? $filters['from'] : null, 'to' => $f->preset === 'custom' ? $filters['to'] : null,
            'target' => $f->target, 'responsible' => $f->responsible,
        ], fn ($v) => $v !== null));
    }

    /** The key without the month suffix: the same card on both tabs. */
    private function kind(): string
    {
        $key = $this->key();

        return str_ends_with($key, self::MONTH_SUFFIX) ? substr($key, 0, -strlen(self::MONTH_SUFFIX)) : $key;
    }

    /** @param  Builder<Activity>  $calls */
    private function responseRate($calls): IndicatorValue
    {
        $reached = ReferenceItem::withTrashed()->where('list', ReferenceList::ActionResult)->where('meta->reached', true)->pluck('id')->all();
        if ($reached === []) {
            return new IndicatorValue(null, IndicatorValue::PERCENT, note: 'Aucun résultat d\'action ne compte comme « joint » (Administration › Référentiels).');
        }

        return new IndicatorValue(self::rate((clone $calls)->whereIn('activities.result_id', $reached)->count(), $calls->count()), IndicatorValue::PERCENT);
    }
}
