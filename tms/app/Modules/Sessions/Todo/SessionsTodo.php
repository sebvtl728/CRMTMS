<?php

namespace App\Modules\Sessions\Todo;

use App\Modules\Core\Access\AccessScope;
use App\Modules\Core\Access\Scopes;
use App\Modules\Core\Todo\TodoSources;
use App\Modules\Core\Users\User;
use App\Modules\Crm\Public\Fiches;
use App\Modules\Sessions\Attendance\Signing\AttendanceSignature;
use App\Modules\Sessions\Attendance\Signing\SignSlot;
use App\Modules\Sessions\Booklets\BookletAccess;
use App\Modules\Sessions\Booklets\BookletProfile;
use App\Modules\Sessions\Booklets\CentrePages;
use App\Modules\Sessions\Booklets\CompanyPages;
use App\Modules\Sessions\Booklets\FollowUpPage;
use App\Modules\Sessions\Booklets\Opening\Commitment;
use App\Modules\Sessions\Booklets\Opening\FollowUpBooklet;
use App\Modules\Sessions\Booklets\PlacementPages;
use App\Modules\Sessions\Enrolments\Enrolment;
use App\Modules\Sessions\Permissions;
use App\Modules\Sessions\Planning\PlacementPeriod;
use App\Modules\Sessions\Public\Paperwork;
use App\Modules\Sessions\Sessions\SessionStatus;
use App\Modules\Sessions\Sessions\StartingSoon;
use App\Modules\Sessions\Sessions\TrainingSession;
use App\Modules\Sessions\SessionsVisibility;
use App\Modules\Sessions\Summary\SessionChecklist;
use App\Modules\Sessions\Trainers\TrainerVisibility;
use App\Modules\Sessions\Trainers\UnavailabilityApprovals;
use Illuminate\Database\Eloquent\Builder;

/** What the Sessions module declares to « À traiter » (2026-11-22). */
final class SessionsTodo
{
    /** A placement ending within these days (or ended) is to deal with. */
    public const PLACEMENT_HORIZON_DAYS = 7;

    /** A page of a month ended for more days is to visa. */
    public const VISA_AFTER_DAYS = 30;

    public static function register(): void
    {
        $manager = fn (User $u): bool => Scopes::of($u, Permissions::ATTENDANCE_MANAGE) !== AccessScope::Trainer;

        TodoSources::register('sessions.starting_soon', 'Sessions', 'Sessions qui démarrent dans 7 jours avec des étapes à faire', Permissions::SESSIONS_VIEW,
            function (User $u): int {
                $today = TrainingSession::today();
                $sessions = SessionsVisibility::sessions(TrainingSession::query(), $u)
                    ->where('training_sessions.status', '<>', SessionStatus::Cancelled->value)
                    ->whereBetween('training_sessions.starts_on', [$today->toDateString(), $today->addDays(StartingSoon::DAYS)->toDateString()])->get();

                return count(array_filter(SessionChecklist::forMany($sessions, $u, $today), fn (array $cards) => SessionChecklist::pending($cards) > 0));
            },
            fn (User $u): string => '/sessions');

        TodoSources::register('sessions.unavailabilities', 'Sessions', 'Indisponibilités de formateurs à valider', Permissions::UNAVAILABILITIES_VALIDATE,
            fn (User $u): int => UnavailabilityApprovals::pending($u)->count(),
            fn (User $u): string => '/indisponibilites');

        TodoSources::register('sessions.catch_ups', 'Sessions', 'Rattrapages d\'émargement à confirmer', Permissions::ATTENDANCE_MANAGE,
            fn (User $u): int => AttendanceSignature::query()->where('kind', '!=', AttendanceSignature::KIND_ON_TIME)
                ->whereNull('confirmed_at')->whereNull('refused_at')
                ->whereIn('slot_id', SignSlot::query()->whereIn('training_session_id', self::managed($u))->select('id'))->count(),
            fn (User $u): string => '/sessions', $manager);

        TodoSources::register('sessions.unvalidated_slots', 'Sessions', 'Demi-journées passées d\'émargement non validées', Permissions::ATTENDANCE_MANAGE,
            fn (User $u): int => SignSlot::query()->where('status', '!=', SignSlot::VALIDATED)
                ->where('date', '<', TrainingSession::today()->toDateString())
                ->whereIn('training_session_id', self::managed($u))->count(),
            fn (User $u): string => '/sessions', $manager);

        // Freelance trainers added by whoever lacks the right, waiting for a holder of it (2026-12-10).
        TodoSources::register('sessions.trainers_to_approve', 'Sessions', 'Formateurs externes à valider', Permissions::TRAINERS_APPROVE,
            fn (User $u): int => TrainerVisibility::toApprove($u)->count(),
            fn (User $u): string => '/admin/trainer-approvals');

        TodoSources::register('sessions.booklet_visa', 'Sessions', 'Livrets avec des pages non visées depuis plus de 30 jours', Permissions::BOOKLETS_MANAGE,
            fn (User $u): int => self::unvisaed($u),
            fn (User $u): string => '/livrets');

        TodoSources::register('sessions.booklet_legal', 'Sessions', 'Livrets d\'apprentissage : représentant légal sans e-mail pour signer', Permissions::BOOKLETS_MANAGE,
            fn (User $u): int => self::legalWithoutEmail($u),
            fn (User $u): string => '/livrets?partie=entreprise');

        TodoSources::register('sessions.booklet_opening', 'Sessions', 'Livrets d\'apprentissage : ouverture non terminée 30 jours après le début du contrat', Permissions::BOOKLETS_MANAGE,
            fn (User $u): int => self::openings($u)['late'],
            fn (User $u): string => '/livrets?partie=entreprise');

        TodoSources::register('sessions.booklet_opening_notes', 'Sessions', 'Livrets d\'apprentissage : erreurs signalées par un signataire', Permissions::BOOKLETS_MANAGE,
            fn (User $u): int => self::openings($u)['notes'],
            fn (User $u): string => '/livrets?partie=entreprise');

        TodoSources::register('sessions.placement_no_tutor', 'Sessions', 'Livrets de stage sans tuteur ou sans e-mail du tuteur', Permissions::BOOKLETS_MANAGE,
            fn (User $u): int => count(array_filter(self::placements($u), fn (array $rows) => array_filter($rows, fn (array $r) => ! self::signed($r, PlacementPages::TUTOR)
                && ($r['tutor'] === null || ! $r['tutor']['email'])) !== [])),
            fn (User $u): string => '/livrets?partie=placement');

        TodoSources::register('sessions.placement_no_trainee_email', 'Sessions', 'Livrets de stage sans e-mail du stagiaire', Permissions::BOOKLETS_MANAGE,
            function (User $u): int {
                $placements = self::placements($u);
                $emails = app(Fiches::class)->personEmails(array_values(array_unique(array_map(fn (string $key) => explode('|', $key)[1], array_keys($placements)))));

                return count(array_filter($placements, function (array $rows, string $key) use ($emails): bool {
                    $email = trim((string) ($emails[explode('|', $key)[1]] ?? ''));

                    return ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false)
                        && array_filter($rows, fn (array $r) => ! self::signed($r, PlacementPages::TRAINEE)) !== [];
                }, ARRAY_FILTER_USE_BOTH));
            },
            fn (User $u): string => '/livrets?partie=placement');
    }

    /**
     * The booklets the user follows (the Formation › Livrets list) with a
     * centre or company page of a month ended more than VISA_AFTER_DAYS ago
     * (Paris) not visaed; never a trainee in the trash or anonymised.
     */
    public static function unvisaed(User $user): int
    {
        $pairs = BookletAccess::parcours($user)->get()->map(fn (Enrolment $e) => ['dossier_id' => $e->dossier_id, 'person_id' => $e->person_id])->values()->all();
        $personIds = array_values(array_unique(array_column($pairs, 'person_id')));
        $fiches = app(Fiches::class);
        $people = $fiches->personLabels($personIds);
        $anonymised = array_flip($fiches->anonymisedIds($personIds));
        $pairs = array_values(array_filter($pairs, fn (array $p) => ! ($people[$p['person_id']]['trashed'] ?? true) && ! isset($anonymised[$p['person_id']])));
        // A month ended more than 30 days ago is a month before the one of that day.
        $before = CentrePages::today()->subDays(self::VISA_AFTER_DAYS)->format('Y-m');
        $profiles = BookletProfile::forMany($pairs);
        $centre = CentrePages::pendingMany($pairs, $before);
        $company = CompanyPages::unvisaedBeforeMany(array_values(array_filter($pairs,
            fn (array $p) => $profiles[BookletProfile::key($p['dossier_id'], $p['person_id'])]['company'])), $before);

        return count(array_filter($pairs, function (array $p) use ($profiles, $centre, $company): bool {
            $key = BookletProfile::key($p['dossier_id'], $p['person_id']);

            return ($profiles[$key]['centre'] && $centre[$key] > 0) || ($company[$key] ?? 0) > 0;
        }));
    }

    /**
     * The booklets the user follows with a company page the apprentice
     * signed and his legal representative must sign (a minor), not signed
     * yet, while the candidature gives no e-mail of the legal representative
     * (his link cannot go). In a fixed number of queries.
     */
    public static function legalWithoutEmail(User $user): int
    {
        $pages = FollowUpPage::query()->where('part', FollowUpPage::COMPANY)
            ->where(fn ($q) => $q->whereNotNull('trainee_signed_at')->orWhere('trainee_paper', true))
            ->whereNull('legal_signed_at')->where('legal_paper', false)
            ->whereIn('dossier_id', BookletAccess::parcours($user)->select('enrolments.dossier_id'))
            ->get(['id', 'dossier_id', 'person_id', 'part', 'month']);
        if ($pages->isEmpty()) {
            return 0;
        }
        // The parcours the user follows (BookletAccess::allows for each page, in one query).
        $allowed = BookletAccess::parcours($user)->whereIn('enrolments.dossier_id', $pages->pluck('dossier_id')->unique()->values()->all())
            ->get(['enrolments.dossier_id', 'enrolments.person_id'])
            ->mapWithKeys(fn (Enrolment $e) => [BookletProfile::key($e->dossier_id, $e->person_id) => true])->all();
        $personIds = $pages->pluck('person_id')->unique()->values()->all();
        $fiches = app(Fiches::class);
        $people = $fiches->personLabels($personIds);
        $anonymised = array_flip($fiches->anonymisedIds($personIds));
        $pages = $pages->filter(fn (FollowUpPage $page) => isset($allowed[BookletProfile::key($page->dossier_id, $page->person_id)])
            && ! ($people[$page->person_id]['trashed'] ?? true) && ! isset($anonymised[$page->person_id]));
        $legal = CompanyPages::legalMany($pages->map(fn (FollowUpPage $page) => ['dossier_id' => $page->dossier_id, 'person_id' => $page->person_id])
            ->unique(fn (array $p) => BookletProfile::key($p['dossier_id'], $p['person_id']))->values()->all());
        $pairs = [];
        foreach ($pages as $page) {
            $key = BookletProfile::key($page->dossier_id, $page->person_id);
            if (isset($legal[$key]) && $legal[$key]['email'] === null && CompanyPages::legalRequiredIn($legal[$key], $page->month->setTimezone('Europe/Paris')->startOfMonth())) {
                $pairs[$key] = true;
            }
        }

        return count($pairs);
    }

    /**
     * The booklets the user follows whose opening was sent and is not
     * visaed 30 days after the start of the contract, and those with an
     * error reported by a signer; never an apprentice in the trash or
     * anonymised. In a fixed number of queries.
     *
     * @return array{late: int, notes: int}
     */
    public static function openings(User $user): array
    {
        $noted = Commitment::query()->whereNotNull('note')->distinct()->pluck('booklet_id')->flip();
        $booklets = FollowUpBooklet::query()->where(fn ($q) => $q->whereNull('visa_at')->orWhereIn('id', $noted->keys()->all()))
            ->get(['id', 'dossier_id', 'person_id', 'visa_at']);
        if ($booklets->isEmpty()) {
            return ['late' => 0, 'notes' => 0];
        }
        $dossierIds = $booklets->pluck('dossier_id')->unique()->values()->all();
        $allowed = BookletAccess::parcours($user)->whereIn('enrolments.dossier_id', $dossierIds)->get(['enrolments.dossier_id', 'enrolments.person_id'])
            ->mapWithKeys(fn (Enrolment $e) => [BookletProfile::key($e->dossier_id, $e->person_id) => true])->all();
        $personIds = $booklets->pluck('person_id')->unique()->values()->all();
        $fiches = app(Fiches::class);
        $people = $fiches->personLabels($personIds);
        $anonymised = array_flip($fiches->anonymisedIds($personIds));
        $contracts = Paperwork::alternanceMany($dossierIds);
        $before = CentrePages::today()->subDays(self::VISA_AFTER_DAYS)->toDateString();
        $out = ['late' => 0, 'notes' => 0];
        foreach ($booklets as $b) {
            $contract = $contracts[$b->dossier_id] ?? null;
            if (! isset($allowed[BookletProfile::key($b->dossier_id, $b->person_id)]) || ($people[$b->person_id]['trashed'] ?? true)
                || isset($anonymised[$b->person_id]) || $contract === null) {
                continue;
            }
            $out['late'] += $b->visa_at === null && ($contract['starts_on'] ?? null) !== null && $contract['starts_on'] <= $before ? 1 : 0;
            $out['notes'] += $noted->has($b->id) ? 1 : 0;
        }

        return $out;
    }

    /**
     * The placements to deal with of the parcours the user follows (the
     * Formation › Livrets list on its « Stage » part): with the placement
     * profile (never an apprentice), ending within PLACEMENT_HORIZON_DAYS
     * or ended, not signed by both; never a trainee in the trash or
     * anonymised (the list keeps them).
     *
     * @return array<string, non-empty-list<array<string, mixed>>> by 'dossier|person'
     */
    private static function placements(User $user): array
    {
        $parcours = BookletAccess::parcours($user)
            ->whereIn('enrolments.training_session_id', PlacementPeriod::query()->select('training_session_id'))->get();
        $pairs = $parcours->map(fn (Enrolment $e) => ['dossier_id' => $e->dossier_id, 'person_id' => $e->person_id])->values()->all();
        $profiles = BookletProfile::forMany($pairs);
        // Never a trainee in the trash or anonymised (the automation skips them too).
        $personIds = array_values(array_unique(array_column($pairs, 'person_id')));
        $fiches = app(Fiches::class);
        $people = $fiches->personLabels($personIds);
        $anonymised = array_flip($fiches->anonymisedIds($personIds));
        $pairs = array_values(array_filter($pairs, fn (array $p) => ($profiles[BookletProfile::key($p['dossier_id'], $p['person_id'])]['placement'] ?? false)
            && ! ($people[$p['person_id']]['trashed'] ?? true) && ! isset($anonymised[$p['person_id']])));
        $horizon = CentrePages::today()->addDays(self::PLACEMENT_HORIZON_DAYS)->toDateString();
        $out = [];
        foreach (PlacementPages::ofMany($pairs) as $key => $rows) {
            $rows = array_values(array_filter($rows, fn (array $r) => $r['state'] !== 'signed' && $r['to'] <= $horizon));
            if ($rows !== []) {
                $out[$key] = $rows;
            }
        }

        return $out;
    }

    /** @param  array<string, mixed>  $row */
    private static function signed(array $row, string $signer): bool
    {
        return $row['page'] !== null && PlacementPages::signedBy($row['page'], $signer);
    }

    /**
     * The live sessions whose attendance the user manages.
     *
     * @return Builder<TrainingSession>
     */
    private static function managed(User $user): Builder
    {
        return SessionsVisibility::sessions(TrainingSession::query(), $user, Permissions::ATTENDANCE_MANAGE)
            ->where('training_sessions.status', '<>', SessionStatus::Cancelled->value)->select('training_sessions.id');
    }
}
