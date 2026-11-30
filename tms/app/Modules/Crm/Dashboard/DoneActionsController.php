<?php

namespace App\Modules\Crm\Dashboard;

use App\Http\Controllers\Controller;
use App\Modules\Core\Users\User;
use App\Modules\Crm\Activities\Activity;
use App\Modules\Crm\Activities\ActivityRows;
use App\Modules\Crm\Dashboard\Indicators\ActivityIndicators;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Detail of the action cards: « Actions faites », « Rendez-vous faits »
 * (ActivityIndicators::done), « Appels faits » (::calls) and « Rendez-vous
 * fixés » (::fixed), with the dashboard filters and the same query as the
 * card, latest first by the card's date (done_at, created_at when fixed).
 */
class DoneActionsController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $user = $request->user();
        assert($user instanceof User);
        $kind = $request->query('kind');
        $filters = DashboardFilters::from($request->query(), CarbonImmutable::now(), (string) $request->query('tab', Indicator::MONTH));
        [$query, $title, $column, $dateLabel] = match ($kind) {
            'meetings' => [ActivityIndicators::done($filters, $user, true), 'Rendez-vous faits', 'done_at', 'Fait le'],
            'calls' => [ActivityIndicators::calls($filters, $user), 'Appels faits', 'done_at', 'Fait le'],
            'fixed' => [ActivityIndicators::fixed($filters, $user), 'Rendez-vous fixés', 'created_at', 'Fixé le'],
            default => [ActivityIndicators::done($filters, $user, false), 'Actions faites', 'done_at', 'Fait le'],
        };

        $page = $query->with(ActivityRows::WITH)
            ->orderByDesc("activities.{$column}")->orderByDesc('activities.id')->paginate(50)->withQueryString();
        /** @var Collection<int, Activity> $items */
        $items = $page->getCollection();
        $page->setCollection(collect(ActivityRows::rows($items, $user))->map(fn (array $row, int $i) => [
            ...$row, 'date' => $items[$i]->{$column}?->toIso8601String(),
        ]));

        return Inertia::render('crm/dashboards/actions', [
            'title' => $title,
            'date_label' => $dateLabel,
            'show_due' => $kind === 'fixed',
            'period' => $filters->label(),
            'back' => '/crm/dashboards?'.http_build_query(array_filter(['tab' => $filters->tab, 'preset' => $filters->preset,
                'from' => $filters->preset === 'custom' ? $filters->from->toDateString() : null, 'to' => $filters->preset === 'custom' ? $filters->to->toDateString() : null,
                'das' => $filters->das, 'target' => $filters->target, 'responsible' => $filters->responsible], fn ($v) => $v !== null)),
            'actions' => $page,
        ]);
    }
}
