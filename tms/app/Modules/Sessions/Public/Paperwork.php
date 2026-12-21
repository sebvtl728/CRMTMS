<?php

namespace App\Modules\Sessions\Public;

use App\Modules\Catalogue\Trainings;
use App\Modules\Core\Users\User;
use App\Modules\Crm\Public\AcceptedQuotes;
use App\Modules\Sessions\Attendance\Attendance;
use App\Modules\Sessions\Attendance\AttendanceClosure;
use App\Modules\Sessions\Attendance\Months;
use App\Modules\Sessions\Dossiers\Dossier;
use App\Modules\Sessions\Dossiers\DossierStatus;
use App\Modules\Sessions\Dossiers\DossierTransitions;
use App\Modules\Sessions\Enrolments\Enrolment;
use App\Modules\Sessions\Enrolments\EnrolmentStatus;
use App\Modules\Sessions\Planning\EnrolmentAdjustment;
use App\Modules\Sessions\Planning\IndividualPlanning;
use App\Modules\Sessions\Planning\PlannedSeance;
use App\Modules\Sessions\Planning\Seance;
use App\Modules\Sessions\Sessions\SessionLocation;
use App\Modules\Sessions\Sessions\SessionPlace;
use App\Modules\Sessions\Sessions\TrainingSession;
use App\Modules\Sessions\SessionsVisibility;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Str;

/**
 * What the training documents (module Documents, 0.10) read of a dossier:
 * Billing::dossier() plus the contact, the places, dates and planned
 * minutes of its sessions and of each trainee (enrolled, confirmed or left:
 * never the waiting list nor a cancelled enrolment). Also moves the dossier
 * along when its convention is sent or signed.
 */
final class Paperwork
{
    public function __construct(private readonly DossierTransitions $transitions) {}

    /**
     * The module owning the alternance contracts (Admissions) tells the
     * contract of a dossier, without Sessions nor Documents knowing it: null
     * when the dossier has none. Kept in the container (one per application).
     *
     * @param  \Closure(string): ?array<string, mixed>  $provider  dossier id => contract (contract_type, starts_on, ends_on, apprentice_person_id, employer_organisation_id, tutor_person_id, employer_signer_person_id, opco_organisation_id, rncp_code, training_id, legal_first_name, legal_last_name, legal_email: the legal representative of the apprentice, url and url_permission: where it is typed)
     */
    public static function registerAlternance(\Closure $provider): void
    {
        app()->instance(self::class.'.alternance', $provider);
        // The grouped reading must tell the same contracts: declared again after this one (registerAlternanceMany).
        app()->forgetInstance(self::class.'.alternance_many');
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function alternance(string $dossierId): ?array
    {
        $provider = app()->bound(self::class.'.alternance') ? app(self::class.'.alternance') : null;

        return $provider instanceof \Closure ? $provider($dossierId) : null;
    }

    /**
     * The same module tells the contracts of many dossiers at once (as
     * alternance()), in a fixed number of queries (« À traiter »); declared
     * after registerAlternance(), which drops it.
     *
     * @param  \Closure(list<string>): array<string, array<string, mixed>>  $provider  dossier ids => [dossier id => contract]
     */
    public static function registerAlternanceMany(\Closure $provider): void
    {
        app()->instance(self::class.'.alternance_many', $provider);
    }

    /**
     * The contracts of these dossiers (those with one only), as alternance()
     * tells each; one call of alternance() per dossier when no module
     * declares the grouped reading.
     *
     * @param  list<string>  $dossierIds
     * @return array<string, array<string, mixed>> dossier id => contract
     */
    public static function alternanceMany(array $dossierIds): array
    {
        $dossierIds = array_values(array_unique($dossierIds));
        if ($dossierIds === []) {
            return [];
        }
        $provider = app()->bound(self::class.'.alternance_many') ? app(self::class.'.alternance_many') : null;
        if ($provider instanceof \Closure) {
            return $provider($dossierIds);
        }
        $out = [];
        foreach ($dossierIds as $id) {
            $contract = self::alternance($id);
            if ($contract !== null) {
                $out[$id] = $contract;
            }
        }

        return $out;
    }

    /**
     * The same module tells which dossiers have an alternance contract, as a
     * subquery of dossier ids (the list of the follow-up booklets).
     *
     * @param  \Closure(): QueryBuilder  $provider
     */
    public static function registerAlternanceDossiers(\Closure $provider): void
    {
        app()->instance(self::class.'.alternance_dossiers', $provider);
    }

    /**
     * Ids of the dossiers with an alternance contract (none when no module
     * declares them), for whereIn().
     */
    public static function alternanceDossierIds(): QueryBuilder
    {
        $provider = app()->bound(self::class.'.alternance_dossiers') ? app(self::class.'.alternance_dossiers') : null;

        return $provider instanceof \Closure ? $provider() : Dossier::query()->select('id')->whereRaw('false')->toBase();
    }

    /**
     * The same module tells every (dossier, apprentice) of an alternance
     * contract, as a subquery with the columns dossier_id, person_id and
     * training_id (the training of the contract, or null): the booklets that
     * exist before any enrolment.
     *
     * @param  \Closure(): QueryBuilder  $provider
     */
    public static function registerAlternanceParcours(\Closure $provider): void
    {
        app()->instance(self::class.'.alternance_parcours', $provider);
    }

    /** The (dossier_id, person_id, training_id) of the alternance contracts (none when no module declares them). */
    public static function alternanceParcours(): QueryBuilder
    {
        $provider = app()->bound(self::class.'.alternance_parcours') ? app(self::class.'.alternance_parcours') : null;

        return $provider instanceof \Closure ? $provider()
            : Dossier::query()->select('id as dossier_id')->selectRaw('null::uuid as person_id, null::uuid as training_id')->whereRaw('false')->toBase();
    }

    /**
     * The same module tells, for many dossiers at once, the apprentice of
     * the alternance contract of each (as alternance()['apprentice_person_id']).
     *
     * @param  \Closure(list<string>): array<string, string>  $provider  dossier ids => [dossier id => person id]
     */
    public static function registerAlternanceApprentices(\Closure $provider): void
    {
        app()->instance(self::class.'.alternance_apprentices', $provider);
    }

    /**
     * @param  list<string>  $dossierIds
     * @return array<string, string> dossier id => apprentice person id (dossiers with a contract only)
     */
    public static function alternanceApprentices(array $dossierIds): array
    {
        $provider = app()->bound(self::class.'.alternance_apprentices') ? app(self::class.'.alternance_apprentices') : null;

        return $provider instanceof \Closure && $dossierIds !== [] ? $provider(array_values(array_unique($dossierIds))) : [];
    }

    /**
     * The same module tells, for a period, the dossiers whose alternance
     * contract covers it (at least one day from $from to $to) and the
     * apprentice of each, in a fixed number of queries (the automation and
     * the quality measures of the company booklet).
     *
     * @param  \Closure(string, string): array<string, string>  $provider  from, to (Y-m-d) => [dossier id => person id]
     */
    public static function registerAlternanceCovering(\Closure $provider): void
    {
        app()->instance(self::class.'.alternance_covering', $provider);
    }

    /**
     * @return array<string, string> dossier id => apprentice person id (none when no module declares them)
     */
    public static function alternanceCovering(string $from, string $to): array
    {
        $provider = app()->bound(self::class.'.alternance_covering') ? app(self::class.'.alternance_covering') : null;

        return $provider instanceof \Closure ? $provider($from, $to) : [];
    }

    /**
     * The module of the candidatures (Admissions) tells the legal
     * representative typed for the candidates of these dossiers, contract or
     * not, in a fixed number of queries.
     *
     * @param  \Closure(list<string>): array<string, array<string, array{legal_first_name: ?string, legal_last_name: ?string, legal_email: ?string, url: string, url_permission: string}>>  $provider  dossier ids => [dossier id => [person id => representative, and where he is typed]]
     */
    public static function registerLegalRepresentatives(\Closure $provider): void
    {
        app()->instance(self::class.'.legal_representatives', $provider);
    }

    /**
     * @param  list<string>  $dossierIds
     * @return array<string, array<string, array{legal_first_name: ?string, legal_last_name: ?string, legal_email: ?string, url: string, url_permission: string}>>
     */
    public static function legalRepresentatives(array $dossierIds): array
    {
        $provider = app()->bound(self::class.'.legal_representatives') ? app(self::class.'.legal_representatives') : null;

        return $provider instanceof \Closure && $dossierIds !== [] ? $provider(array_values(array_unique($dossierIds))) : [];
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function dossier(string $dossierId): ?array
    {
        $billing = Billing::dossier($dossierId);
        if ($billing === null) {
            return null;
        }
        $dossier = Dossier::withTrashed()->findOrFail($dossierId);
        $sessions = TrainingSession::withTrashed()->whereKey(array_column($billing['sessions'], 'id'))->get()->keyBy('id');
        $enrolments = Enrolment::query()->whereKey(array_column($billing['enrolments'], 'id'))->get()->keyBy('id');

        return [
            ...$billing,
            'contact_person_id' => $dossier->contact_person_id,
            // The address the quote of the dossier reached (signer, else sent to): the default recipient without a contact e-mail.
            'quote_email' => $dossier->quote_id === null ? null : app(AcceptedQuotes::class)->recipientEmail($dossier->quote_id),
            'alternance' => self::alternance($dossierId),
            'sessions' => array_map(function (array $s) use ($sessions): array {
                $session = $sessions[$s['id']];

                return [
                    ...$s,
                    'training_id' => $session->training_id,
                    'planned_minutes' => self::minutes($session->planned_hours),
                    'place' => self::place($session),
                ];
            }, $billing['sessions']),
            'trainees' => array_values(array_map(function (array $e) use ($enrolments, $sessions): array {
                $enrolment = $enrolments[$e['id']];

                return [
                    'enrolment_id' => $e['id'],
                    'person_id' => $e['person_id'],
                    'session_id' => $e['session_id'],
                    'entered_on' => $e['entered_on'],
                    'left_on' => $e['left_on'],
                    'status' => $e['status'],
                    'planned_minutes' => self::minutes($enrolment->planned_hours ?? $sessions[$e['session_id']]->planned_hours),
                ];
            }, $billing['enrolments'])),
        ];
    }

    /**
     * One trainee for the per-trainee documents (convocation, attestation,
     * certificate): the session (cancelled or not), the planned séances
     * (date order), the planned and realised minutes (RealisedHours).
     * $completeOn (the last day, at 13:30, the automatic certificates): the
     * live séances of that day not recorded yet for the trainee count as
     * realised (its afternoon, and a morning not entered yet).
     *
     * @return array<string, mixed>|null
     */
    public static function enrolment(string $enrolmentId, ?string $completeOn = null): ?array
    {
        $enrolment = Str::isUuid($enrolmentId) ? Enrolment::query()->find($enrolmentId) : null;
        if ($enrolment === null) {
            return null;
        }
        $session = TrainingSession::withTrashed()->findOrFail($enrolment->training_session_id);
        $hours = RealisedHours::forEnrolment($enrolment->id);
        // His individual planning: his séances, at his hours.
        $seances = collect(IndividualPlanning::seancesOf(collect([$enrolment]))[$enrolment->id] ?? []);
        if ($completeOn !== null) {
            $recorded = Attendance::query()->where('enrolment_id', $enrolment->id)->pluck('seance_id')->map(fn ($id) => (string) $id)->all();
            $hours['realised_minutes'] = (int) $hours['realised_minutes'] + (int) $seances
                ->filter(fn (PlannedSeance $p) => $p->seance->date->toDateString() === $completeOn && ! in_array($p->seance->id, $recorded, true))->sum('minutes');
        }

        return [
            'id' => $enrolment->id,
            'status' => $enrolment->status->value,
            'person_id' => $enrolment->person_id,
            'dossier_id' => $enrolment->dossier_id,
            'entered_on' => $enrolment->entered_on?->toDateString(),
            'left_on' => $enrolment->left_on?->toDateString(),
            'planned_minutes' => self::minutes($enrolment->planned_hours ?? $session->planned_hours),
            'realised_minutes' => (int) $hours['realised_minutes'],
            'session' => [
                'id' => $session->id,
                'label' => $session->label(app(Trainings::class)->findMany([$session->training_id])[$session->training_id]->title ?? null),
                'training_id' => $session->training_id,
                'starts_on' => $session->starts_on->toDateString(),
                'ends_on' => $session->ends_on->toDateString(),
                'place' => self::place($session),
                'cancelled' => $session->isCancelled(),
            ],
            'schedule' => $seances->map(fn (PlannedSeance $p) => [
                'date' => $p->seance->date->toDateString(),
                'starts_at' => $p->start,
                'ends_at' => $p->end,
                'place' => $p->seance->place_text,
            ])->values()->all(),
        ];
    }

    /**
     * The confirmed sessions (stored state, never cancelled nor trashed)
     * whose first live séance falls between $from and $to (Paris days,
     * inclusive): the automatic convocations (2026-11-22).
     *
     * @return list<array{session_id: string, starts_on: string}>
     */
    public static function confirmedSessionsStartingBetween(string $from, string $to): array
    {
        return Seance::query()->where('status', '!=', Seance::CANCELLED)
            ->whereIn('training_session_id', TrainingSession::query()->where('status', 'confirmed')->select('id'))
            ->groupBy('training_session_id')->selectRaw('training_session_id, min(date) as first_day')
            ->havingRaw('min(date) between ? and ?', [$from, $to])->orderBy('first_day')->toBase()->get()
            ->map(fn ($row) => ['session_id' => (string) $row->training_session_id, 'starts_on' => CarbonImmutable::parse($row->first_day)->toDateString()])
            ->values()->all();
    }

    /**
     * The live sessions (never cancelled nor trashed) whose attendance is
     * final: every month from their first to their last live séance closed,
     * the last closing since $since (the automatic certificates, 2026-11-22).
     * Starts from the few closures since $since.
     *
     * @return list<string>
     */
    public static function sessionsFinallyClosedSince(CarbonImmutable $since): array
    {
        $candidates = AttendanceClosure::query()->whereNotNull('closed_at')->where('closed_at', '>=', $since)
            ->distinct()->pluck('training_session_id')->map(fn ($id) => (string) $id)->all();
        // A catch-up closed in its host session lets the trainee's own session be looked at again.
        $candidates = array_values(array_unique([...$candidates, ...Enrolment::query()
            ->whereIn('id', EnrolmentAdjustment::query()->select('enrolment_id')->where('kind', EnrolmentAdjustment::ADDED_SEANCE)
                ->whereIn('seance_id', Seance::query()->select('id')->whereIn('training_session_id', $candidates)))
            ->distinct()->pluck('training_session_id')->map(fn ($id) => (string) $id)->all()]));
        if ($candidates === []) {
            return [];
        }
        $spans = Seance::query()->where('status', '!=', Seance::CANCELLED)->whereIn('training_session_id', $candidates)
            ->whereIn('training_session_id', TrainingSession::query()->where('status', '!=', 'cancelled')->select('id'))
            ->groupBy('training_session_id')->selectRaw('training_session_id, min(date) as first_day, max(date) as last_day')->toBase()->get();
        $out = [];
        foreach ($spans as $span) {
            $months = Months::between(CarbonImmutable::parse((string) $span->first_day), CarbonImmutable::parse((string) $span->last_day));
            $closed = AttendanceClosure::query()->where('training_session_id', $span->training_session_id)->whereNotNull('closed_at')
                ->whereIn('month', array_map(fn (string $m) => $m.'-01', $months))->count();
            if ($closed === count($months)) {
                $out[] = (string) $span->training_session_id;
            }
        }

        return $out;
    }

    /**
     * Whether a séance added to the trainee from another session (a
     * catch-up, individual planning) still waits: its month not closed in
     * its host session, or (with $after, a Paris day) held after that day.
     * The automatic certificates wait for it.
     */
    public static function catchUpPending(string $enrolmentId, ?string $after = null): bool
    {
        if (! Str::isUuid($enrolmentId)) {
            return false;
        }
        $added = Seance::query()->where('status', Seance::PLANNED)
            ->whereIn('id', EnrolmentAdjustment::query()->select('seance_id')->where('enrolment_id', $enrolmentId)->where('kind', EnrolmentAdjustment::ADDED_SEANCE))
            ->get(['training_session_id', 'date']);
        foreach ($added as $seance) {
            if ($after !== null && $seance->date->toDateString() > $after) {
                return true;
            }
            $closed = AttendanceClosure::query()->where('training_session_id', $seance->training_session_id)->whereNotNull('closed_at')
                ->where('month', Months::of($seance->date->toDateString())->toDateString())->exists();
            if ($after === null && ! $closed) {
                return true;
            }
        }

        return false;
    }

    /**
     * The stored state and first live séance of a session (the automatic
     * convocations' notice), null when unknown or without séance.
     *
     * @return array{status: string, first_day: string}|null
     */
    public static function sessionStart(string $sessionId): ?array
    {
        $session = TrainingSession::query()->find($sessionId);
        $first = $session === null ? null : Seance::query()->where('training_session_id', $sessionId)->where('status', '!=', Seance::CANCELLED)->min('date');

        return $first === null ? null : ['status' => $session->status->value, 'first_day' => CarbonImmutable::parse($first)->toDateString()];
    }

    /**
     * The trainees to convene automatically (2026-11-22): enrolled or
     * confirmed (never waitlisted, abandoned nor cancelled), not left before
     * the first day $startsOn, in order of entry.
     *
     * @return list<array{id: string, person_id: string}>
     */
    public static function convocable(string $sessionId, string $startsOn): array
    {
        return Enrolment::query()->where('training_session_id', $sessionId)
            ->whereIn('status', EnrolmentStatus::values([EnrolmentStatus::Enrolled, EnrolmentStatus::Confirmed]))
            ->where(fn ($q) => $q->whereNull('left_on')->orWhere('left_on', '>=', $startsOn))
            ->orderByRaw('entered_on asc nulls first')->orderBy('created_at')->orderBy('id')->get(['id', 'person_id'])
            ->map(fn (Enrolment $e) => ['id' => (string) $e->id, 'person_id' => (string) $e->person_id])->values()->all();
    }

    /**
     * The live sessions (never cancelled nor trashed) ending on $date with a
     * live séance that day (the certificates of the last day, at 13:30).
     *
     * @return list<string>
     */
    public static function sessionsEndingWithSeanceOn(string $date): array
    {
        return Seance::query()->where('status', '!=', Seance::CANCELLED)->where('date', $date)
            ->whereIn('training_session_id', TrainingSession::query()->where('status', '!=', 'cancelled')->where('ends_on', $date)->select('id'))
            ->distinct()->pluck('training_session_id')->map(fn ($id) => (string) $id)->all();
    }

    /** Whether the trainee was entered absent at a séance of $date. */
    public static function absentOn(string $enrolmentId, string $date): bool
    {
        return Attendance::query()->where('enrolment_id', $enrolmentId)->where('status', 'absent')
            ->whereIn('seance_id', Seance::query()->where('date', $date)->select('id'))->exists();
    }

    /**
     * The trainees of a session who receive documents (enrolled, confirmed,
     * left), in order of entry.
     *
     * @return list<string>
     */
    public static function sessionEnrolments(string $sessionId): array
    {
        return array_column(self::sessionTrainees($sessionId), 'id');
    }

    /**
     * sessionEnrolments() with what a list of the session's documents
     * shows of each, in one query.
     *
     * @return list<array{id: string, person_id: string, dossier_id: string, left_on: ?string}>
     */
    public static function sessionTrainees(string $sessionId): array
    {
        return Enrolment::query()->where('training_session_id', $sessionId)
            ->whereIn('status', EnrolmentStatus::values(EnrolmentStatus::SHARING_THE_PRICE))
            ->orderByRaw('entered_on asc nulls first')->orderBy('created_at')->orderBy('id')
            ->get(['id', 'person_id', 'dossier_id', 'left_on'])
            ->map(fn (Enrolment $e) => [
                'id' => (string) $e->id,
                'person_id' => (string) $e->person_id,
                'dossier_id' => (string) $e->dossier_id,
                'left_on' => $e->left_on?->toDateString(),
            ])->values()->all();
    }

    /**
     * The trainees (sessionEnrolments) and last day of these sessions, for
     * the summary cards of the documents, in two queries.
     *
     * @param  list<string>  $sessionIds
     * @return array<string, array{ends_on: string, enrolment_ids: list<string>}>
     */
    public static function sessionsOverview(array $sessionIds): array
    {
        $enrolments = Enrolment::query()->whereIn('training_session_id', $sessionIds)
            ->whereIn('status', EnrolmentStatus::values(EnrolmentStatus::SHARING_THE_PRICE))->get(['id', 'training_session_id'])->groupBy('training_session_id');

        return TrainingSession::query()->whereKey($sessionIds)->get(['id', 'ends_on'])->mapWithKeys(fn (TrainingSession $s) => [$s->id => [
            'ends_on' => $s->ends_on->toDateString(),
            'enrolment_ids' => ($enrolments[$s->id] ?? collect())->pluck('id')->map(fn ($id) => (string) $id)->values()->all(),
        ]])->all();
    }

    public static function allows(User $user, string $permission, string $dossierId): bool
    {
        return Billing::allows($user, $permission, $dossierId);
    }

    /**
     * allows() for several dossiers in one query: the ids among $dossierIds
     * that $permission (and its scope) reaches.
     *
     * @param  list<string>  $dossierIds
     * @return list<string>
     */
    public static function allowedDossiers(User $user, string $permission, array $dossierIds): array
    {
        $dossierIds = array_values(array_unique(array_filter($dossierIds, fn (string $id) => Str::isUuid($id))));
        if ($dossierIds === []) {
            return [];
        }

        return Dossier::query()->whereKey($dossierIds)->get()
            ->filter(fn (Dossier $d) => SessionsVisibility::allows($user, $permission, $d))
            ->map(fn (Dossier $d) => (string) $d->id)->values()->all();
    }

    /** « Convention envoyée » from « Créé »; any later state stays as it is. */
    public function markConventionSent(string $dossierId, CarbonImmutable $on): void
    {
        $dossier = Dossier::query()->find($dossierId);
        if ($dossier !== null && $dossier->status === DossierStatus::Created) {
            $this->transitions->sendConvention($dossier, $on);
        }
    }

    /** « Convocations envoyées » from « Convention signée » only; any other state stays as it is. */
    public function markConvocationsSent(string $dossierId, CarbonImmutable $on): void
    {
        $dossier = Dossier::query()->find($dossierId);
        if ($dossier !== null && $dossier->status === DossierStatus::ConventionSigned) {
            $this->transitions->sendConvocations($dossier, $on);
        }
    }

    /** « Convention signée » from « Créé » (both steps) or « Convention envoyée »; later states stay. */
    public function markConventionSigned(string $dossierId, CarbonImmutable $on): void
    {
        $dossier = Dossier::query()->find($dossierId);
        if ($dossier === null) {
            return;
        }
        if ($dossier->status === DossierStatus::Created) {
            $dossier = $this->transitions->sendConvention($dossier, $on);
        }
        if ($dossier->status === DossierStatus::ConventionSent) {
            $this->transitions->signConvention($dossier, $on);
        }
    }

    private static function minutes(?string $hours): ?int
    {
        return $hours === null || ! is_numeric($hours) ? null : BigDecimal::of($hours)->multipliedBy(60)->toScale(0, RoundingMode::HALF_UP)->toInt();
    }

    /** The address of the session (SessionPlace); « Distanciel » or « Chez le client » when there is none to print. */
    private static function place(TrainingSession $session): ?string
    {
        $text = trim((string) $session->location_text);

        return match ($session->location_kind) {
            SessionLocation::Remote->value => SessionLocation::Remote->label(),
            SessionLocation::Client->value => $text !== '' ? $text : SessionLocation::Client->label(),
            default => SessionPlace::of($session),
        };
    }
}
