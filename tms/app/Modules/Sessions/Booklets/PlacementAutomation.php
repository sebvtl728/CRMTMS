<?php

namespace App\Modules\Sessions\Booklets;

use App\Exceptions\UserFacingHttpException;
use App\Modules\Core\Automation\AutomationSends;
use App\Modules\Core\Automation\AutomationSettings;
use App\Modules\Crm\Public\Fiches;
use App\Modules\Sessions\Attendance\Attendances;
use App\Modules\Sessions\Dossiers\Dossier;
use App\Modules\Sessions\Enrolments\Enrolment;
use App\Modules\Sessions\Planning\PlacementPeriod;
use App\Modules\Sessions\Planning\PlacementPeriodHost;
use App\Modules\Sessions\Sessions\TrainingSession;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The automation of the placement booklet (spec 2026-11-30, § 7; off by
 * default, Administration › Automatismes): on the trainee's own last day of
 * a placement at 13:30 (tms:automation:last-day; a pass missed is caught up
 * within CATCH_UP_DAYS), the link of his page to the trainee unless his part
 * is signed (online or on paper) or a link of his is open, once per page
 * (AutomationSends); a sending that cannot leave (no e-mail) is given back
 * and tried again the next passes. The tutor's link follows the trainee's
 * signature (PlacementAnswering). Each morning (DailyAutomations
 * « placement_booklet »), reminders at J+7 and J+14 of the first link sent to
 * the current signer of a part still unsigned with a link open (a former
 * tutor's link reminds nobody): a new link, the former one closed.
 * Never for the apprentice of the dossier (PlacementPages).
 */
final class PlacementAutomation
{
    public const CATCH_UP_DAYS = 30;

    public const REMINDER_DAYS = [1 => 7, 2 => 14];

    public function __construct(private readonly FollowUpLinks $links, private readonly Fiches $fiches) {}

    /** The 13:30 pass: the number of links sent. */
    public function runLastDay(CarbonImmutable $now): int
    {
        if (! AutomationSettings::placementBooklet()) {
            return 0;
        }
        $today = $now->setTimezone('Europe/Paris')->startOfDay();
        $from = $today->subDays(self::CATCH_UP_DAYS)->toDateString();
        $to = $today->toDateString();
        // The periods whose common end, or a trainee's own end, falls in the window (sessions out of the trash).
        $periodIds = PlacementPeriod::query()
            ->whereIn('training_session_id', TrainingSession::query()->select('id'))
            ->where(fn ($q) => $q->whereBetween('ends_on', [$from, $to])
                ->orWhereIn('id', PlacementPeriodHost::query()->whereBetween('ends_on', [$from, $to])->select('placement_period_id')))
            ->pluck('id')->all();
        if ($periodIds === []) {
            return 0;
        }
        $pairs = Enrolment::query()->whereIn('status', Attendances::ATTENDING)
            ->whereIn('training_session_id', PlacementPeriod::query()->whereKey($periodIds)->select('training_session_id'))
            ->whereIn('dossier_id', Dossier::query()->select('id'))
            ->get(['dossier_id', 'person_id'])
            ->map(fn (Enrolment $e) => ['dossier_id' => $e->dossier_id, 'person_id' => $e->person_id])
            ->unique(fn (array $p) => BookletProfile::key($p['dossier_id'], $p['person_id']))->values()->all();
        $personIds = array_values(array_unique(array_column($pairs, 'person_id')));
        $people = $this->fiches->personLabels($personIds);
        $anonymised = array_flip($this->fiches->anonymisedIds($personIds));
        $wanted = array_flip($periodIds);

        $sent = 0;
        foreach (PlacementPages::ofMany($pairs) as $key => $rows) {
            [$dossierId, $personId] = explode('|', $key);
            if (($people[$personId]['trashed'] ?? true) || isset($anonymised[$personId])) {
                continue;
            }
            foreach ($rows as $row) {
                $page = $row['page'];
                if (! isset($wanted[$row['period_id']]) || $row['enrolment_id'] === null || $row['to'] < $from || $row['to'] > $to
                    || ($page !== null && (PlacementPages::signedBy($page, FollowUpLink::TRAINEE) || FollowUpLinks::openFor($page, FollowUpLink::TRAINEE) !== null))) {
                    continue;
                }
                $page ??= PlacementPages::page($row['period_id'], $dossierId, $personId);
                $sent += $this->send($page, FollowUpLink::TRAINEE, AutomationSends::PLACEMENT_BOOKLET, FollowUpLink::TRAINEE);
            }
        }

        return $sent;
    }

    /** The morning pass (reminders): the number of links sent. */
    public function run(CarbonImmutable $today): int
    {
        if (! AutomationSettings::placementBooklet()) {
            return 0;
        }
        $today = $today->setTimezone('Europe/Paris')->startOfDay();
        $sent = 0;
        $open = FollowUpLink::query()->whereNull('closed_at')->where('expires_at', '>', now())
            ->whereIn('follow_up_page_id', FollowUpPage::query()->where('part', FollowUpPage::PLACEMENT)
                ->whereIn('dossier_id', Dossier::query()->select('id'))->select('id'))
            ->get();
        foreach ($open as $link) {
            $page = FollowUpPage::query()->find($link->follow_up_page_id);
            // A former tutor's link is dead (FollowUpLinks::usable): nobody is reminded through it.
            if ($page === null || PlacementPages::signedBy($page, $link->signer) || $this->fiches->anonymisedIds([$page->person_id]) !== []
                || ($link->signer === FollowUpLink::TUTOR && FollowUpLinks::tutorOf($page) !== $link->person_id)) {
                continue;
            }
            // Counted from the first link sent to this person (a new tutor starts again); the claims are keyed by it.
            $first = FollowUpLink::query()->where('follow_up_page_id', $page->id)->where('signer', $link->signer)
                ->where('person_id', $link->person_id)->orderBy('created_at')->orderBy('id')->firstOrFail();
            $days = (int) CarbonImmutable::parse((string) $first->created_at)->setTimezone('Europe/Paris')->startOfDay()->diffInDays($today, false);
            // The reminders due and not sent yet: one e-mail, every due reminder claimed with it.
            $due = array_keys(array_filter(self::REMINDER_DAYS, fn (int $after) => $days >= $after));
            $claimed = array_values(array_filter($due, fn (int $n) => AutomationSends::claim(AutomationSends::PLACEMENT_BOOKLET_REMINDER, $first->id, $link->signer.':'.$n)));
            if ($claimed === []) {
                continue;
            }
            try {
                $this->links->send($page, $link->signer, null);
                $sent++;
            } catch (Throwable $e) {
                // No e-mail, signed meanwhile or an unexpected error: tried again the next passes.
                foreach ($claimed as $n) {
                    AutomationSends::release(AutomationSends::PLACEMENT_BOOKLET_REMINDER, $first->id, $link->signer.':'.$n);
                }
                self::unexpected($e, $page);
            }
        }

        return $sent;
    }

    private function send(FollowUpPage $page, string $signer, string $kind, string $occurrence): int
    {
        if (! AutomationSends::claim($kind, $page->id, $occurrence)) {
            return 0;
        }
        try {
            $this->links->send($page, $signer, null);

            return 1;
        } catch (Throwable $e) {
            // No e-mail, signed on paper meanwhile or an unexpected error: tried again the next passes.
            AutomationSends::release($kind, $page->id, $occurrence);
            self::unexpected($e, $page);

            return 0;
        }
    }

    /** An unexpected error is logged (without personal data); an expected refusal is not. */
    private static function unexpected(Throwable $e, FollowUpPage $page): void
    {
        if (! $e instanceof UserFacingHttpException) {
            Log::warning('Automatic booklet link skipped.', ['page' => $page->id, 'error' => $e::class]);
        }
    }
}
