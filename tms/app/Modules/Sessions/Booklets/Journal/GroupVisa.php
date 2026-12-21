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
use Illuminate\Validation\ValidationException;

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
                    $journal['ahead'] => 'future',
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
                CentrePages::visa($row['dossier_id'], $row['person_id'], $month, $user, ready: true);
                $out['done']++;
            } catch (UserFacingHttpException|ValidationException $e) {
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
     * centre page of that month he follows is not visaed (« Mon planning »).
     *
     * @return list<array{label: string, month_label: string, href: string}>
     */
    public function toVisa(User $user, Trainer $trainer): array
    {
        if (! $user->can(Permissions::BOOKLETS_MANAGE)) {
            return [];
        }
        $first = CentrePages::today()->startOfMonth()->subMonth();
        $last = $first->endOfMonth()->toDateString();
        $month = $first->format('Y-m');
        $sessions = TrainingSession::query()->whereIn('training_id', $this->trainings->withFollowUpBooklet())
            ->whereIn('id', Seance::query()->where('trainer_id', $trainer->id)->where('status', '<>', Seance::CANCELLED)
                ->whereBetween('date', [$first->toDateString(), $last])->select('training_session_id'))
            ->orderBy('starts_on')->orderBy('id')->get();
        $pairs = $this->followed($user, $sessions->modelKeys());
        $all = array_values(array_unique(array_merge([], ...array_values($pairs)), SORT_REGULAR));
        if ($all === []) {
            return [];
        }
        $journals = MonthJournal::forMany($all, $first->toDateString(), $last);
        $visaed = FollowUpPage::query()->where('part', FollowUpPage::CENTRE)->where('month', $first->toDateString())->whereNotNull('visa_at')
            ->whereIn('person_id', array_column($all, 'person_id'))->get(['dossier_id', 'person_id'])
            ->mapWithKeys(fn (FollowUpPage $p) => [BookletProfile::key($p->dossier_id, $p->person_id) => true]);
        // Who has nothing that month (left before, not there yet) is not waited for.
        $waits = function (array $pair) use ($journals, $visaed, $month): bool {
            $key = BookletProfile::key($pair['dossier_id'], $pair['person_id']);

            return isset($journals[$key][$month]) && ! isset($visaed[$key]);
        };
        $sessions = $sessions->filter(fn (TrainingSession $s) => array_filter($pairs[$s->id] ?? [], $waits) !== []);
        $labels = $sessions->isEmpty() ? [] : PlanningRows::sessionLabels($sessions);

        return $sessions->map(fn (TrainingSession $s): array => [
            'label' => $labels[$s->id], 'month_label' => CentrePages::label($first), 'href' => self::href($s->id, $month),
        ])->values()->all();
    }

    /** The user follows at least one centre booklet of the session. */
    public function opens(User $user, TrainingSession $session): bool
    {
        return $this->pairs($user, $session) !== [];
    }

    /**
     * The trainees of the session whose centre booklet the user follows.
     *
     * @return list<array{dossier_id: string, person_id: string}>
     */
    public function pairs(User $user, TrainingSession $session): array
    {
        return $this->followed($user, [$session->id])[$session->id] ?? [];
    }

    /**
     * The trainees of these sessions whose booklet has a centre part and is
     * followed by the user, whatever opens it to him (the session, another
     * one of the dossier, the contract).
     *
     * @param  array<int, string>  $sessionIds
     * @return array<string, list<array{dossier_id: string, person_id: string}>> by session
     */
    private function followed(User $user, array $sessionIds): array
    {
        $enrolments = Enrolment::query()->whereIn('training_session_id', $sessionIds)->whereIn('status', Attendances::ATTENDING)->get();
        if ($enrolments->isEmpty()) {
            return [];
        }
        $reached = BookletAccess::parcours($user)->whereIn('enrolments.dossier_id', $enrolments->pluck('dossier_id')->unique()->all())
            ->whereIn('enrolments.person_id', $enrolments->pluck('person_id')->unique()->all())->get()
            ->mapWithKeys(fn (Enrolment $e) => [BookletProfile::key($e->dossier_id, $e->person_id) => true]);
        $pair = fn (Enrolment $e): array => ['dossier_id' => $e->dossier_id, 'person_id' => $e->person_id];
        $enrolments = $enrolments->filter(fn (Enrolment $e) => isset($reached[BookletProfile::key($e->dossier_id, $e->person_id)]));
        $centre = BookletProfile::centreEnrolmentsMany($enrolments->map($pair)->values()->all());

        $out = [];
        foreach ($enrolments as $e) {
            $key = BookletProfile::key($e->dossier_id, $e->person_id);
            if (($centre[$key] ?? []) !== []) {
                $out[$e->training_session_id][$key] = $pair($e);
            }
        }

        return array_map('array_values', $out);
    }
}
