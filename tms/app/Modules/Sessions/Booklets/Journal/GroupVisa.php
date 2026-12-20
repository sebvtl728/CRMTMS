<?php

namespace App\Modules\Sessions\Booklets\Journal;

use App\Exceptions\UserFacingHttpException;
use App\Modules\Catalogue\Trainings;
use App\Modules\Core\Users\User;
use App\Modules\Crm\Public\Fiches;
use App\Modules\Sessions\Attendance\Attendances;
use App\Modules\Sessions\Booklets\BookletAccess;
use App\Modules\Sessions\Booklets\BookletProfile;
use App\Modules\Sessions\Booklets\CentrePages;
use App\Modules\Sessions\Booklets\FollowUpPage;
use App\Modules\Sessions\Enrolments\Enrolment;
use App\Modules\Sessions\Permissions;
use App\Modules\Sessions\Planning\PlanningRows;
use App\Modules\Sessions\Planning\Seance;
use App\Modules\Sessions\Planning\SeanceRows;
use App\Modules\Sessions\Sessions\TrainingSession;
use App\Modules\Sessions\Trainers\Trainer;
use Carbon\CarbonImmutable;

/**
 * « Viser le mois » (spec 2026-12-20 « depuis la séance » § 8): the centre
 * pages of a session for a month, who is ready (last séance over, signed by
 * the trainee, every row complete) and what the others miss. The visa of the
 * ready ones goes through CentrePages::visa, one transaction each: a refusal
 * never undoes the others. Only the booklets the user reaches (BookletAccess).
 *
 * @phpstan-type VisaRow array{dossier_id: string, person_id: string, name: string, complete: int, total: int, signed: ?string, signed_at: ?string, visa: ?array{by: ?string, at: string}, last: ?string, state: 'visaed'|'future'|'incomplete'|'to_sign'|'ready', missing: list<array{date: string, module: string, trainer: ?string, what: string}>}
 */
final class GroupVisa
{
    public function __construct(private readonly Fiches $fiches, private readonly Trainings $trainings) {}

    /**
     * By name; only those with something this month (a séance or a page).
     *
     * @return list<VisaRow>
     */
    public function rows(User $user, TrainingSession $session, string $month): array
    {
        $pairs = $this->pairs($user, $session);
        $first = CarbonImmutable::createFromFormat('!Y-m', $month) ?: throw new \InvalidArgumentException('Mois invalide.');
        $journals = MonthJournal::forMany($pairs, $first->toDateString(), $first->endOfMonth()->toDateString());
        $names = $this->fiches->personLabels(array_column($pairs, 'person_id'));
        $pages = FollowUpPage::query()->where('part', FollowUpPage::CENTRE)->where('month', $first->toDateString())
            ->whereIn('dossier_id', array_column($pairs, 'dossier_id'))->whereIn('person_id', array_column($pairs, 'person_id'))->get()
            ->keyBy(fn (FollowUpPage $p) => BookletProfile::key($p->dossier_id, $p->person_id));
        $by = User::query()->whereIn('id', $pages->pluck('visa_by')->filter()->unique()->all())->pluck('name', 'id');

        $missing = [];
        foreach ($journals as $key => $months) {
            $journal = $months[$month] ?? null;
            $missing[$key] = $journal === null ? [] : array_values(array_filter([...$journal['rows'], ...$journal['added']], fn (array $r) => $r['state'] !== MonthJournal::OK));
        }
        $trainerOf = Seance::query()->whereIn('id', array_unique(array_column(array_merge([], ...array_values($missing)), 'seance_id')))->pluck('trainer_id', 'id');
        $trainers = SeanceRows::trainerLabels($trainerOf->filter()->unique()->values()->all());
        $today = CentrePages::today()->toDateString();

        $rows = [];
        foreach ($pairs as $pair) {
            $key = BookletProfile::key($pair['dossier_id'], $pair['person_id']);
            $journal = $journals[$key][$month] ?? null;
            if ($journal === null) {
                continue;
            }
            $page = $pages->get($key);
            $all = [...$journal['rows'], ...$journal['added']];
            $rows[] = [
                ...$pair,
                'name' => $names[$pair['person_id']]['label'] ?? 'Stagiaire',
                'complete' => count(MonthJournal::complete($all)),
                'total' => count($all),
                'signed' => match (true) {
                    $page?->trainee_signed_at !== null => $page->trainee_link_id === null ? CentrePages::ON_SITE : CentrePages::ONLINE,
                    $page !== null && $page->trainee_paper => CentrePages::PAPER,
                    default => null,
                },
                'signed_at' => $page?->trainee_signed_at?->setTimezone('Europe/Paris')->format('d/m/Y'),
                'visa' => $page?->visa_at === null ? null : [
                    'by' => $page->visa_by === null ? null : ($by[$page->visa_by] ?? null),
                    'at' => $page->visa_at->setTimezone('Europe/Paris')->format('d/m/Y'),
                ],
                'last' => $journal['last'],
                'state' => match (true) {
                    $page?->visa_at !== null => 'visaed',
                    ($journal['last'] ?? '') > $today => 'future',
                    $missing[$key] !== [] => 'incomplete',
                    ! $journal['signed'] => 'to_sign',
                    default => 'ready',
                },
                'missing' => array_map(fn (array $r): array => [
                    'date' => $r['date'], 'module' => $r['module'], 'trainer' => $trainers[$trainerOf[$r['seance_id']] ?? ''] ?? null, 'what' => $r['state'],
                ], $missing[$key]),
            ];
        }
        usort($rows, fn (array $a, array $b) => [mb_strtolower($a['name']), $a['dossier_id']] <=> [mb_strtolower($b['name']), $b['dossier_id']]);

        return $rows;
    }

    /**
     * @return array{done: int, failed: list<string>} « failed »: name and reason
     */
    public function visa(User $user, TrainingSession $session, string $month): array
    {
        $out = ['done' => 0, 'failed' => []];
        foreach ($this->rows($user, $session, $month) as $row) {
            if ($row['state'] !== 'ready') {
                continue;
            }
            try {
                CentrePages::visa($row['dossier_id'], $row['person_id'], $month, $user);
                $out['done']++;
            } catch (UserFacingHttpException $e) {
                $out['failed'][] = $row['name'].' ('.rtrim($e->getMessage(), '.').')';
            }
        }

        return $out;
    }

    /** The user follows the booklet of this person, enrolled in this session, with a centre part. */
    public function reaches(User $user, TrainingSession $session, string $dossierId, string $personId): bool
    {
        return in_array(['dossier_id' => $dossierId, 'person_id' => $personId], $this->pairs($user, $session), true);
    }

    /** The last finished month of the session, or its first one while it runs. */
    public static function defaultMonth(TrainingSession $session): string
    {
        $month = min(CentrePages::today()->startOfMonth()->subMonth()->format('Y-m'), $session->ends_on->format('Y-m'));

        return max($month, $session->starts_on->format('Y-m'));
    }

    public static function href(string $sessionId, string $month): string
    {
        return route('sessions.booklets.group', [$sessionId, $month], false);
    }

    /**
     * The sessions where the trainer had a séance last month and where a
     * centre page of that month is not visaed (« Mon planning »).
     *
     * @return list<array{label: string, month_label: string, href: string}>
     */
    public function toVisa(User $user, Trainer $trainer): array
    {
        if (! $user->can(Permissions::BOOKLETS_MANAGE)) {
            return [];
        }
        $first = CentrePages::today()->startOfMonth()->subMonth();
        $sessions = TrainingSession::query()->whereIn('training_id', $this->trainings->withFollowUpBooklet())
            ->whereIn('id', Seance::query()->where('trainer_id', $trainer->id)->where('status', '<>', Seance::CANCELLED)
                ->whereBetween('date', [$first->toDateString(), $first->endOfMonth()->toDateString()])->select('training_session_id'))
            ->whereIn('id', Enrolment::query()->whereIn('status', Attendances::ATTENDING)
                ->whereNotExists(FollowUpPage::query()->select('id')->where('part', FollowUpPage::CENTRE)->where('month', $first->toDateString())->whereNotNull('visa_at')
                    ->whereColumn('follow_up_pages.dossier_id', 'enrolments.dossier_id')->whereColumn('follow_up_pages.person_id', 'enrolments.person_id'))
                ->select('training_session_id'))
            ->orderBy('starts_on')->orderBy('id')->get();
        $labels = $sessions->isEmpty() ? [] : PlanningRows::sessionLabels($sessions);

        return $sessions->map(fn (TrainingSession $s): array => [
            'label' => $labels[$s->id], 'month_label' => CentrePages::label($first), 'href' => self::href($s->id, $first->format('Y-m')),
        ])->values()->all();
    }

    /**
     * @return list<array{dossier_id: string, person_id: string}>
     */
    private function pairs(User $user, TrainingSession $session): array
    {
        $pairs = BookletAccess::parcours($user)->where('enrolments.training_session_id', $session->id)->get()
            ->map(fn (Enrolment $e) => ['dossier_id' => $e->dossier_id, 'person_id' => $e->person_id])->values()->all();
        $centre = BookletProfile::centreEnrolmentsMany($pairs);

        return array_values(array_filter($pairs, fn (array $p) => ($centre[BookletProfile::key($p['dossier_id'], $p['person_id'])] ?? []) !== []));
    }
}
