<?php

namespace App\Modules\Sessions\Planning;

use App\Exceptions\UserFacingHttpException;
use App\Modules\Crm\Public\SessionQuotes;
use App\Modules\Sessions\Attendance\AttendanceClosure;
use App\Modules\Sessions\Attendance\MonthlyHour;
use App\Modules\Sessions\Modules\DatingMode;
use App\Modules\Sessions\Modules\SessionModule;
use App\Modules\Sessions\Modules\SessionModules;
use App\Modules\Sessions\Public\SentPapers;
use App\Modules\Sessions\Sessions\SessionStatus;
use App\Modules\Sessions\Sessions\TrainingSession;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The last day of a session (`ends_on`, always stored).
 *
 *  - Left empty (`ends_on_auto`): estimated from the hours still to plan, at
 *    7 h a working day, then the day of the last séance once they all are.
 *  - Typed: kept, and moved back only when a séance or a placement goes
 *    beyond it. Never brought forward by itself: align() on demand.
 *
 * Never before a placement, a dated interval module, nor inside a month
 * closed or with monthly hours. An interval module without an end date
 * lasts as long as its session.
 *
 * settle() runs under the FOR UPDATE lock of the session, in the
 * transaction of what moved it (séances, modules, placements, the form).
 */
final class SessionEnd
{
    public const DAY_MINUTES = 420;

    /** A séance is at most this many years after the start: a mistyped year does not stretch the session. */
    public const MAX_YEARS = 3;

    public const NOT_ALIGNABLE = 'La fin de la session ne peut pas être avancée : des heures restent à planifier, ou elle est déjà alignée.';

    /**
     * @param  CarbonImmutable|null  $from  the first day the hours left can be planned on (today by default)
     */
    public static function settle(TrainingSession $locked, ?CarbonImmutable $from = null): void
    {
        if ($locked->isCancelled()) {
            return;
        }
        $state = self::state($locked);
        $end = $state['floor'];
        if (! $locked->ends_on_auto) {
            $end = max($end, $locked->ends_on->toDateString());
        } elseif (! $state['complete']) {
            $start = $locked->starts_on->toDateString();
            if ($state['open_ended']) {
                $end = max($end, self::estimate($start, $state['planned']));
            }
            if ($state['remaining'] > 0) {
                $next = $state['last'] === null ? $start : WorkingDays::day($state['last'])->addDay()->toDateString();
                $end = max($end, self::estimate(max($next, ($from ?? TrainingSession::today())->toDateString()), $state['remaining']));
            }
        }
        if ($end !== $locked->ends_on->toDateString()) {
            $locked->ends_on = CarbonImmutable::parse($end);
            $locked->save();
        }
    }

    /** The working day on which $minutes are done, from $from at 7 h a day ($from itself without hours). */
    public static function estimate(string $from, int $minutes): string
    {
        return $minutes <= 0 ? $from : WorkingDays::nth($from, intdiv($minutes + self::DAY_MINUTES - 1, self::DAY_MINUTES));
    }

    /**
     * What the « Planning » tab shows: whether the end is an estimate, and
     * the day a typed end could be brought forward to.
     *
     * @return array{auto: bool, estimated: bool, align_to: ?string}
     */
    public static function show(TrainingSession $session): array
    {
        $state = self::state($session);

        return [
            'auto' => $session->ends_on_auto,
            'estimated' => $session->ends_on_auto && ! $state['complete'],
            'align_to' => self::alignTo($session, $state),
        ];
    }

    /** « Aligner la fin »: a typed end brought forward to the last séance, every hour planned (409 otherwise). */
    public static function align(TrainingSession $session): void
    {
        DB::transaction(function () use ($session): void {
            $locked = TrainingSession::query()->lockForUpdate()->findOrFail($session->id);
            Seances::assertSessionOpen($locked);
            $to = self::alignTo($locked, self::state($locked));
            if ($to === null) {
                throw new UserFacingHttpException(409, self::NOT_ALIGNABLE);
            }
            $locked->ends_on = CarbonImmutable::parse($to);
            $locked->save();
        });
    }

    /** The last day a séance or a placement of the session may be on. */
    public static function latest(TrainingSession $session): string
    {
        return max($session->ends_on->toDateString(), $session->starts_on->addYears(self::MAX_YEARS)->toDateString());
    }

    /**
     * Every day: a session on an estimated end reached with séances left to
     * plan is not over, its estimate goes on from tomorrow.
     */
    public static function postponeRunning(CarbonImmutable $today): int
    {
        $ids = TrainingSession::query()->where('ends_on_auto', true)->where('ends_on', '<=', $today->toDateString())
            ->whereIn('status', array_map(fn (SessionStatus $s) => $s->value, SessionStatus::SETTABLE))->orderBy('id')->pluck('id');
        $moved = 0;
        foreach ($ids as $id) {
            $moved += DB::transaction(function () use ($id, $today): int {
                $locked = TrainingSession::query()->lockForUpdate()->find($id);
                if ($locked === null || ! $locked->ends_on_auto) {
                    return 0;
                }
                $before = $locked->ends_on->toDateString();
                self::settle($locked, $today->addDay());

                return $locked->ends_on->toDateString() === $before ? 0 : 1;
            });
        }

        return $moved;
    }

    /**
     * What to tell once a write may have moved the end from $before: a
     * sentence for the confirmation (an automatic end), a warning (a typed
     * end moved, papers already sent with the old date).
     *
     * @param  string|null  $typed  the end just typed in the form
     * @return array{status: string, warning: ?string}
     */
    public static function told(TrainingSession $session, string $before, ?string $typed = null): array
    {
        $now = TrainingSession::withTrashed()->findOrFail($session->id);
        $end = $now->ends_on->toDateString();
        if ($end === $before && ($typed === null || $typed === $end)) {
            return ['status' => '', 'warning' => null];
        }
        $status = '';
        $warnings = [];
        if ($now->ends_on_auto) {
            $status = (self::state($now)['complete'] ? ' La session se termine le ' : ' Fin de la session estimée au ').Conflicts::french($end).'.';
        } elseif ($end !== ($typed ?? $before)) {
            $warnings[] = 'La fin de la session passe du '.Conflicts::french($typed ?? $before).' au '.Conflicts::french($end)
                .' : une séance ou un stage dépasse la date saisie.';
        }
        if ($end !== $before) {
            $quotes = SessionQuotes::sent($now->id);
            $sent = [...($quotes === 0 ? [] : [$quotes.' devis']), ...SentPapers::of($now->id)];
            if ($sent !== []) {
                $warnings[] = 'Déjà envoyés avec l\'ancienne date de fin : '.implode(', ', $sent).'.';
            }
        }

        return ['status' => $status, 'warning' => $warnings === [] ? null : implode(' ', $warnings)];
    }

    /**
     * @param  array{floor: string, last: ?string, planned: int, remaining: int, open_ended: bool, complete: bool}  $state
     */
    private static function alignTo(TrainingSession $session, array $state): ?string
    {
        return ! $session->ends_on_auto && $state['complete'] && $state['last'] !== null && $state['floor'] < $session->ends_on->toDateString()
            ? $state['floor'] : null;
    }

    /**
     * floor: the earliest possible end; last: the day of the last planned
     * séance; planned: the minutes of the modules; remaining: those of the
     * modules in séances not planned yet; open_ended: an interval module
     * lasts as long as the session; complete: nothing left to estimate.
     *
     * @return array{floor: string, last: ?string, planned: int, remaining: int, open_ended: bool, complete: bool}
     */
    private static function state(TrainingSession $session): array
    {
        $end = $session->ends_on->toDateString();
        $scheduled = SessionModules::scheduledMinutes($session);
        $modules = SessionModule::query()->where('training_session_id', $session->id)->get();
        $last = Seance::query()->where('training_session_id', $session->id)->where('status', Seance::PLANNED)->max('date');
        $last = $last === null ? null : substr((string) $last, 0, 10);
        $placement = PlacementPeriod::query()->live()->where('training_session_id', $session->id)->max('ends_on');

        $days = [$session->starts_on->toDateString(), $last, $placement === null ? null : substr((string) $placement, 0, 10)];
        $remaining = 0;
        $openEnded = $modules->isEmpty();
        foreach ($modules as $module) {
            if ($module->dating_mode === DatingMode::Seances->value) {
                $remaining += max(0, (int) $module->planned_minutes - ($scheduled[$module->id] ?? 0));
            } elseif ($module->ends_on === null || (! $session->ends_on_auto && $module->ends_on->toDateString() === $end)) {
                $openEnded = true;
                $days[] = $module->starts_on?->toDateString();
            } elseif ($session->ends_on_auto || $module->ends_on->toDateString() < $end) {
                // On a typed end, a module left outside its session is flagged, never followed.
                $days[] = $module->ends_on->toDateString();
            }
        }
        // A month closed, or with hours typed for the month, is not cut short.
        $month = max([
            (string) AttendanceClosure::query()->where('training_session_id', $session->id)->whereNotNull('closed_at')->max('month'),
            (string) MonthlyHour::query()->whereIn('session_module_id', $modules->pluck('id'))->max('month'),
        ]);
        if ($month !== '') {
            $days[] = min($end, CarbonImmutable::parse($month)->endOfMonth()->toDateString());
        }

        return [
            'floor' => max(array_filter($days, fn (?string $day) => $day !== null)),
            'last' => $last,
            'planned' => (int) $modules->sum('planned_minutes'),
            'remaining' => $remaining,
            'open_ended' => $openEnded,
            'complete' => $remaining === 0 && ! $openEnded,
        ];
    }
}
