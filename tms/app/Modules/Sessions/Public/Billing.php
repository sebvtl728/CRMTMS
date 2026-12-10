<?php

namespace App\Modules\Sessions\Public;

use App\Modules\Catalogue\Trainings;
use App\Modules\Core\References\ReferenceItem;
use App\Modules\Core\Users\User;
use App\Modules\Sessions\AbandonRule;
use App\Modules\Sessions\Amounts;
use App\Modules\Sessions\Attendance\Attendance;
use App\Modules\Sessions\Attendance\AttendanceClosure;
use App\Modules\Sessions\Attendance\MonthlyHour;
use App\Modules\Sessions\Attendance\Months;
use App\Modules\Sessions\Dossiers\Dossier;
use App\Modules\Sessions\Dossiers\DossierLine;
use App\Modules\Sessions\Dossiers\DossierSchedule;
use App\Modules\Sessions\Dossiers\DossierStatus;
use App\Modules\Sessions\Enrolments\Enrolment;
use App\Modules\Sessions\Enrolments\EnrolmentStatus;
use App\Modules\Sessions\Fundings\Funding;
use App\Modules\Sessions\Fundings\FundingStatus;
use App\Modules\Sessions\Modules\DatingMode;
use App\Modules\Sessions\Modules\SessionModule;
use App\Modules\Sessions\Modules\SessionModules;
use App\Modules\Sessions\Permissions;
use App\Modules\Sessions\Planning\Seance;
use App\Modules\Sessions\Sessions\TrainingSession;
use App\Modules\Sessions\SessionsVisibility;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use LogicException;

/**
 * Public service of what the invoicing (Finance, 0.9) reads of a dossier:
 * plain arrays, amounts in integer cents, minutes as integers, Paris days
 * and months (« 2026-09 »); Finance never names a table of Sessions.
 *
 *  - dossier(): the dossier, its lines, the enrolments sharing its price
 *    (enrolled, confirmed, abandoned: never waitlisted nor cancelled), its
 *    fundings (refused ones included, with their state) and the sessions of
 *    its enrolments;
 *  - hours(): realised, planned and unjustified absent minutes per
 *    enrolment, and per session of a line priced for the group (see the
 *    method); a fixed number of queries whatever the number of trainees;
 *  - allows(): whether a right (and its scope) reaches one dossier;
 *  - dossiersFor(): the dossiers a user reaches (sessions.dossiers.view and
 *    its scope), for the lists of the invoicing;
 *  - lockDossier(): the row lock of a dossier, taken first by the drafts
 *    and the validation of its invoices;
 *  - dossiersOfTrainees(): the dossiers of people (their anonymisation).
 *
 * @phpstan-type EnrolmentHours array{enrolment_id: string, session_id: string, planned_minutes: int, realised_minutes: int, absent_minutes: int, all_months_closed: bool, closed_months: list<string>}
 * @phpstan-type SessionHours array{session_id: string, planned_minutes: int, realised_minutes: int, all_months_closed: bool, closed_months: list<string>}
 */
final class Billing
{
    /**
     * The dossier as the invoicing reads it, null when unknown (a dossier in
     * the trash is still given: its invoices stay readable, « trashed »).
     *
     * @return array<string, mixed>|null
     */
    public static function dossier(string $dossierId): ?array
    {
        return self::dossiers([$dossierId])[strtolower($dossierId)] ?? null;
    }

    /**
     * dossier() for several dossiers at once, keyed by id (the unknown ones
     * left out), in a fixed number of queries whatever their number.
     *
     * @param  list<string>  $dossierIds
     * @return array<string, array<string, mixed>>
     */
    public static function dossiers(array $dossierIds): array
    {
        $dossierIds = array_values(array_unique(array_filter($dossierIds, fn (string $id) => Str::isUuid($id))));
        if ($dossierIds === []) {
            return [];
        }
        $dossiers = Dossier::withTrashed()->with('lines')->whereKey($dossierIds)->get();
        if ($dossiers->isEmpty()) {
            return [];
        }
        $ids = $dossiers->pluck('id')->all();
        $allEnrolments = self::enrolmentsOf($ids);
        $forceMajeure = ReferenceItem::withTrashed()->whereKey($allEnrolments->pluck('abandon_reason_id')->filter()->unique()->values()->all())
            ->get(['id', 'meta'])->filter(fn (ReferenceItem $i) => ($i->meta['force_majeure'] ?? false) === true)->pluck('id')->all();
        $allFundings = Funding::query()->whereIn('dossier_id', $ids)->orderBy('created_at')->orderBy('id')->get();
        $externalTypes = ReferenceItem::withTrashed()->whereKey($allFundings->pluck('funding_type_id')->unique()->values()->all())
            ->get(['id', 'meta'])->filter(fn (ReferenceItem $i) => ($i->meta['external_billing'] ?? false) === true)->pluck('id')->all();
        $allSessions = TrainingSession::withTrashed()->whereKey($allEnrolments->pluck('training_session_id')->unique()->values()->all())
            ->orderBy('starts_on')->orderBy('number')->get();
        $trainings = app(Trainings::class)->findMany($allSessions->pluck('training_id')->unique()->values()->all());
        $spans = DossierSchedule::spans($ids);
        $today = Dossier::today();

        $result = [];
        foreach ($dossiers as $dossier) {
            $enrolments = $allEnrolments->where('dossier_id', $dossier->id)->values();
            $fundings = $allFundings->where('dossier_id', $dossier->id)->values();
            $sessionIds = $enrolments->pluck('training_session_id')->unique()->all();
            $sessions = $allSessions->whereIn('id', $sessionIds)->values();
            $result[$dossier->id] = self::shapeDossier($dossier, $enrolments, $fundings, $sessions, $trainings, $forceMajeure, $externalTypes, $spans[$dossier->id] ?? null, $today);
        }

        return $result;
    }

    /**
     * @param  Collection<int, Enrolment>  $enrolments
     * @param  Collection<int, Funding>  $fundings
     * @param  Collection<int, TrainingSession>  $sessions
     * @param  array<string, mixed>  $trainings
     * @param  list<mixed>  $forceMajeure
     * @param  list<mixed>  $externalTypes
     * @param  array{starts_on: CarbonImmutable, ends_on: CarbonImmutable}|null  $span
     * @return array<string, mixed>
     */
    private static function shapeDossier(Dossier $dossier, Collection $enrolments, Collection $fundings, Collection $sessions, array $trainings, array $forceMajeure, array $externalTypes, ?array $span, CarbonImmutable $today): array
    {
        $order = $sessions->pluck('id')->flip();
        $rule = AbandonRule::forDossier($dossier);

        return [
            'id' => $dossier->id,
            'number' => $dossier->number,
            'company_id' => $dossier->company_id,
            'das_id' => $dossier->das_id,
            'responsible_user_id' => $dossier->responsible_user_id,
            'created_by' => $dossier->created_by,
            'status' => $dossier->effectiveStatus($today, $span ?? ['starts_on' => null, 'ends_on' => null])->value,
            'trashed' => $dossier->trashed(),
            'contractor' => ['type' => $dossier->accountType(), 'id' => $dossier->accountId()],
            // The particulier's withdrawal delay runs from it (Finance 0.9.1).
            'convention_signed_on' => $dossier->convention_signed_on?->toDateString(),
            'price_cents' => $dossier->priceCents(),
            'abandon' => ['mode' => $rule['mode'], 'dedit_percent' => $rule['dedit_percent']],
            'lines' => $dossier->lines->map(fn (DossierLine $l) => [
                'id' => $l->id,
                'kind' => $l->kind,
                'pricing_mode' => $l->pricing_mode,
                'label' => $l->label,
                'total_cents' => Amounts::cents((string) $l->total_ht),
                'unit' => $l->unit,
                'quantity' => (string) $l->quantity,
                'unit_price_cents' => Amounts::cents((string) $l->unit_price),
                'discount_percent' => (string) $l->discount_percent,
                'das_id' => $l->das_id,
                'training_id' => $l->training_id,
                'session_ids' => $enrolments->where('dossier_line_id', $l->id)->pluck('training_session_id')->unique()
                    ->sortBy(fn (string $id) => $order[$id] ?? PHP_INT_MAX)->values()->all(),
            ])->values()->all(),
            'enrolments' => $enrolments->map(fn (Enrolment $e) => [
                'id' => $e->id,
                'line_id' => $e->dossier_line_id,
                'person_id' => $e->person_id,
                'status' => $e->status->value,
                'price_share_cents' => $e->price_share === null ? null : Amounts::cents((string) $e->price_share),
                'session_id' => $e->training_session_id,
                'entered_on' => $e->entered_on?->toDateString(),
                'left_on' => $e->left_on?->toDateString(),
                'abandoned' => $e->status === EnrolmentStatus::Abandoned,
                // A force majeure abandon never costs a dédit (AbandonRule).
                'force_majeure' => $e->abandon_reason_id !== null && in_array($e->abandon_reason_id, $forceMajeure, true),
            ])->values()->all(),
            'fundings' => $fundings->map(fn (Funding $f) => [
                'id' => $f->id,
                'funder' => ['type' => $f->funderType(), 'id' => $f->funderId()],
                'type_id' => $f->funding_type_id,
                'external_billing' => in_array($f->funding_type_id, $externalTypes, true),
                'amount_cents' => Amounts::cents((string) $f->amount),
                'status' => $f->status->value,
                'agreement_number' => $f->agreement_number,
                'pays_directly' => $f->pays_directly,
                'advance_percent' => $f->advance_percent,
                'advance_on' => $f->advance_on?->toDateString(),
                'line_id' => $f->dossier_line_id,
                'enrolment_id' => $f->enrolment_id,
            ])->values()->all(),
            'sessions' => $sessions->map(fn (TrainingSession $s) => [
                'id' => $s->id,
                'starts_on' => $s->starts_on->toDateString(),
                'ends_on' => $s->ends_on->toDateString(),
                'status' => $s->effectiveStatus($today)->value,
                'label' => $s->label(isset($trainings[$s->training_id]) ? $trainings[$s->training_id]->title : null),
            ])->values()->all(),
        ];
    }

    /**
     * Minutes of the dossier, the rules of RealisedHours (a cancelled séance
     * never counts; only within the trainee's entry and leaving days, months
     * for interval hours):
     *
     *  - per enrolment sharing the price: planned = the enrolment's planned
     *    minutes (its planned hours, else the session's modules); realised =
     *    attendance minutes + interval monthly hours; absent = unjustified
     *    absences of past séances (« absent »: the séance's minutes,
     *    « partiel »: what is missing; « absence justifiée », present or
     *    nothing entered: 0); interval modules never give absences;
     *  - per session of a line priced for the group: planned = its modules'
     *    planned minutes; realised = the minutes of its planned séances held
     *    (date before today, Paris, whatever was entered as attendance) +
     *    for each interval module, month by month, the most hours entered for
     *    one of the dossier's trainees (the group trains together);
     *  - $untilMonth (« 2026-10 »): only the closed months of each session up
     *    to it count; null: everything entered so far;
     *  - all_months_closed: every month of the session's dates is closed;
     *    closed_months: the session's closed months.
     *
     * @return array{enrolments: list<EnrolmentHours>, sessions: list<SessionHours>}
     *
     * @throws InvalidArgumentException a malformed month
     */
    public static function hours(string $dossierId, ?string $untilMonth = null): array
    {
        return self::hoursMany([$dossierId], $untilMonth)[strtolower($dossierId)] ?? ['enrolments' => [], 'sessions' => []];
    }

    /**
     * hours() for several dossiers at once, keyed by dossier id (every
     * valid id given gets an entry), in a fixed number of queries whatever
     * their number.
     *
     * @param  list<string>  $dossierIds
     * @return array<string, array{enrolments: list<EnrolmentHours>, sessions: list<SessionHours>}>
     *
     * @throws InvalidArgumentException a malformed month
     */
    public static function hoursMany(array $dossierIds, ?string $untilMonth = null): array
    {
        $until = $untilMonth === null ? null : (Months::parse($untilMonth) ?? throw new InvalidArgumentException("Mois invalide : {$untilMonth}"));
        $dossierIds = array_values(array_unique(array_map('strtolower', array_filter($dossierIds, fn (string $id) => Str::isUuid($id)))));
        if ($dossierIds === []) {
            return [];
        }
        $allEnrolments = self::enrolmentsOf($dossierIds);
        $ids = $allEnrolments->pluck('id')->all();
        $sessionIds = $allEnrolments->pluck('training_session_id')->unique()->values()->all();
        $groupLines = DossierLine::query()->whereIn('dossier_id', $dossierIds)->where('pricing_mode', DossierLine::GROUP)->pluck('id')->all();
        $allGroupSessionIds = $allEnrolments->whereIn('dossier_line_id', $groupLines)->pluck('training_session_id')->unique()->values()->all();
        $today = Dossier::today()->toDateString();

        $allSessions = TrainingSession::withTrashed()->whereKey($sessionIds)->orderBy('starts_on')->orderBy('number')->get(['id', 'starts_on', 'ends_on']);
        $modules = SessionModule::query()->whereIn('training_session_id', $sessionIds)
            ->get(['id', 'training_session_id', 'planned_minutes', 'dating_mode'])->groupBy('training_session_id');
        // Séances added to these trainees from other sessions (catch-ups): their months close with their host session.
        $added = DB::table('enrolment_adjustments')->join('seances', 'seances.id', '=', 'enrolment_adjustments.seance_id')
            ->whereIn('enrolment_adjustments.enrolment_id', $ids)->where('enrolment_adjustments.kind', 'added_seance')
            ->whereNull('seances.deleted_at')->where('seances.status', '<>', Seance::CANCELLED)
            ->selectRaw("enrolment_adjustments.enrolment_id, seances.training_session_id, to_char(seances.date, 'YYYY-MM') as month")->distinct()->get();
        /** @var array<string, list<string>> $closed */
        $closed = AttendanceClosure::query()->whereIn('training_session_id', [...$sessionIds, ...$added->pluck('training_session_id')->unique()->all()])->whereNotNull('closed_at')
            ->orderBy('month')->get(['training_session_id', 'month'])->groupBy('training_session_id')
            ->map(fn ($rows) => $rows->map(fn (AttendanceClosure $c) => Months::key($c->month))->values()->all())->all();

        // Attendance per trainee and month: realised minutes and unjustified absences of past séances.
        $attendance = Attendance::query()
            ->join('seances', 'seances.id', '=', 'attendances.seance_id')
            ->join('enrolments', 'enrolments.id', '=', 'attendances.enrolment_id')
            // His own hours at the séance (individual planning): his duration, never the séance's.
            ->leftJoin('enrolment_adjustments as own', fn ($j) => $j->on('own.seance_id', '=', 'attendances.seance_id')
                ->on('own.enrolment_id', '=', 'attendances.enrolment_id')->whereNotNull('own.starts_at'))
            ->whereIn('attendances.enrolment_id', $ids)
            ->whereNull('seances.deleted_at')
            ->where('seances.status', '<>', Seance::CANCELLED)
            ->where(fn ($q) => $q->whereNull('enrolments.entered_on')->orWhereColumn('seances.date', '>=', 'enrolments.entered_on'))
            ->where(fn ($q) => $q->whereNull('enrolments.left_on')->orWhereColumn('seances.date', '<=', 'enrolments.left_on'))
            ->groupByRaw("attendances.enrolment_id, seances.training_session_id, to_char(seances.date, 'YYYY-MM')")
            ->selectRaw("attendances.enrolment_id as enrolment_id, seances.training_session_id as session_id, to_char(seances.date, 'YYYY-MM') as month, sum(attendances.minutes)::bigint as realised"
                .', sum(case when seances.date < ?::date and attendances.status = ? then coalesce(own.duration_minutes, seances.duration_minutes)'
                .' when seances.date < ?::date and attendances.status = ? then greatest(coalesce(own.duration_minutes, seances.duration_minutes) - attendances.minutes, 0)'
                .' else 0 end)::bigint as absent', [$today, Attendance::ABSENT, $today, Attendance::PARTIAL])
            ->toBase()->get();

        // Interval hours per trainee, module and month, within his months.
        $monthly = MonthlyHour::query()
            ->join('enrolments', 'enrolments.id', '=', 'monthly_hours.enrolment_id')
            ->whereIn('monthly_hours.enrolment_id', $ids)
            ->where(fn ($q) => $q->whereNull('enrolments.entered_on')->orWhereRaw("monthly_hours.month >= date_trunc('month', enrolments.entered_on)::date"))
            ->where(fn ($q) => $q->whereNull('enrolments.left_on')->orWhereRaw("monthly_hours.month <= date_trunc('month', enrolments.left_on)::date"))
            ->groupByRaw("monthly_hours.enrolment_id, monthly_hours.session_module_id, to_char(monthly_hours.month, 'YYYY-MM')")
            ->selectRaw("monthly_hours.enrolment_id as enrolment_id, monthly_hours.session_module_id as module_id, to_char(monthly_hours.month, 'YYYY-MM') as month"
                .', sum(monthly_hours.minutes)::bigint as minutes')
            ->toBase()->get();

        // Séances held of the group sessions, per month.
        $held = Seance::query()->whereIn('training_session_id', $allGroupSessionIds)
            ->where('status', Seance::PLANNED)->where('date', '<', $today)
            ->groupByRaw("training_session_id, to_char(date, 'YYYY-MM')")
            ->selectRaw("training_session_id, to_char(date, 'YYYY-MM') as month, sum(duration_minutes)::bigint as minutes")
            ->toBase()->get();

        $counts = function (string $sessionId, string $month) use ($until, $closed): bool {
            return $until === null || ($month <= Months::key($until) && in_array($month, $closed[$sessionId] ?? [], true));
        };
        $planned = fn (string $sessionId): int => (int) ($modules[$sessionId] ?? new Collection)->sum(fn (SessionModule $m) => $m->planned_minutes ?? 0);
        $sessionMonths = $allSessions->mapWithKeys(fn (TrainingSession $s) => [$s->id => Months::between($s->starts_on, $s->ends_on)])->all();
        $allClosed = fn (string $sessionId): bool => isset($sessionMonths[$sessionId])
            && array_diff($sessionMonths[$sessionId], $closed[$sessionId] ?? []) === [];

        $sessionOf = $allEnrolments->pluck('training_session_id', 'id')->all();
        $dossierOf = $allEnrolments->pluck('dossier_id', 'id')->all();
        $realised = [];
        $absent = [];
        foreach ($attendance as $row) {
            // A catch-up counts once its month is closed in the session that held it.
            if ($counts((string) $row->session_id, $row->month)) {
                $realised[$row->enrolment_id] = ($realised[$row->enrolment_id] ?? 0) + (int) $row->realised;
                $absent[$row->enrolment_id] = ($absent[$row->enrolment_id] ?? 0) + (int) $row->absent;
            }
        }
        /** @var array<string, array<string, int>> $groupInterval dossier => session|module|month => most minutes of one of its trainees */
        $groupInterval = [];
        foreach ($monthly as $row) {
            $sessionId = $sessionOf[$row->enrolment_id];
            if (! $counts($sessionId, $row->month)) {
                continue;
            }
            $realised[$row->enrolment_id] = ($realised[$row->enrolment_id] ?? 0) + (int) $row->minutes;
            $dossierId = (string) $dossierOf[$row->enrolment_id];
            $key = $sessionId.'|'.$row->module_id.'|'.$row->month;
            $groupInterval[$dossierId][$key] = max($groupInterval[$dossierId][$key] ?? 0, (int) $row->minutes);
        }

        $result = [];
        foreach ($dossierIds as $dossierId) {
            $enrolments = $allEnrolments->where('dossier_id', $dossierId);
            $groupSessionIds = $enrolments->whereIn('dossier_line_id', $groupLines)->pluck('training_session_id')->unique()->values()->all();

            $byEnrolment = $enrolments->map(fn (Enrolment $e) => [
                'enrolment_id' => $e->id,
                'session_id' => $e->training_session_id,
                'planned_minutes' => SessionModules::minutesOf($e->planned_hours) ?? $planned($e->training_session_id),
                'realised_minutes' => $realised[$e->id] ?? 0,
                'absent_minutes' => $absent[$e->id] ?? 0,
                'all_months_closed' => $allClosed($e->training_session_id)
                    && $added->where('enrolment_id', $e->id)->every(fn ($a) => in_array($a->month, $closed[$a->training_session_id] ?? [], true)),
                'closed_months' => $closed[$e->training_session_id] ?? [],
            ])->values()->all();

            $bySession = [];
            foreach ($allSessions->whereIn('id', $groupSessionIds) as $session) {
                $minutes = 0;
                foreach ($held as $row) {
                    if ($row->training_session_id === $session->id && $counts($session->id, $row->month)) {
                        $minutes += (int) $row->minutes;
                    }
                }
                $intervalModules = ($modules[$session->id] ?? new Collection)
                    ->filter(fn (SessionModule $m) => $m->dating_mode === DatingMode::Interval->value)->pluck('id')->all();
                foreach ($groupInterval[$dossierId] ?? [] as $key => $value) {
                    [$sessionId, $moduleId] = explode('|', $key);
                    if ($sessionId === $session->id && in_array($moduleId, $intervalModules, true)) {
                        $minutes += $value;
                    }
                }
                $bySession[] = [
                    'session_id' => $session->id,
                    'planned_minutes' => $planned($session->id),
                    'realised_minutes' => $minutes,
                    'all_months_closed' => $allClosed($session->id),
                    'closed_months' => $closed[$session->id] ?? [],
                ];
            }
            $result[$dossierId] = ['enrolments' => $byEnrolment, 'sessions' => $bySession];
        }

        return $result;
    }

    /**
     * The dossiers (out of the trash) $user reaches by $permission and its
     * scope (sessions.dossiers.view by default; Finance passes its own
     * rights, whose own / das / all are read on the dossier), as a query of
     * their ids, to use as a subquery (whereIn('dossier_id',
     * Billing::dossiersFor(...))). Filters: company_id, das_id,
     * responsible_user_id; started_by (a Paris day): only the dossiers
     * neither cancelled nor settled with a trainee sharing the price in a
     * session (not in the trash) started on or before that day - those
     * that may have something to invoice; with_trashed: dossiers in the
     * trash too (their validated invoices stay listed).
     *
     * @param  array{company_id?: string|null, das_id?: string|null, responsible_user_id?: string|null, started_by?: string|null, with_trashed?: bool}  $filters
     * @return Builder<Dossier>
     */
    public static function dossiersFor(User $user, array $filters = [], string $permission = Permissions::DOSSIERS_VIEW): Builder
    {
        return SessionsVisibility::dossiers(($filters['with_trashed'] ?? false) ? Dossier::withTrashed() : Dossier::query(), $user, $permission)
            ->when($filters['company_id'] ?? null, fn (Builder $q, string $id) => $q->where('dossiers.company_id', $id))
            ->when($filters['das_id'] ?? null, fn (Builder $q, string $id) => $q->where('dossiers.das_id', $id))
            ->when($filters['responsible_user_id'] ?? null, fn (Builder $q, string $id) => $q->where('dossiers.responsible_user_id', $id))
            ->when($filters['started_by'] ?? null, fn (Builder $q, string $day) => $q
                ->whereNotIn('dossiers.status', [DossierStatus::Cancelled->value, DossierStatus::Settled->value])
                ->whereExists(fn ($sub) => $sub->selectRaw('1')->from('enrolments')
                    ->join('training_sessions', 'training_sessions.id', '=', 'enrolments.training_session_id')
                    ->whereColumn('enrolments.dossier_id', 'dossiers.id')
                    ->whereIn('enrolments.status', EnrolmentStatus::values(EnrolmentStatus::SHARING_THE_PRICE))
                    ->whereNull('training_sessions.deleted_at')
                    ->where('training_sessions.starts_on', '<=', $day)))
            ->select('dossiers.id');
    }

    /**
     * Number of these dossiers keyed by id, trashed ones included (the lists
     * of invoices); unknown ids are left out.
     *
     * @param  list<string>  $ids
     * @return array<string, array{number: string, trashed: bool}>
     */
    public static function numbers(array $ids): array
    {
        $ids = array_values(array_unique(array_filter($ids, fn (string $id) => Str::isUuid($id))));
        if ($ids === []) {
            return [];
        }

        return Dossier::withTrashed()->whereKey($ids)->get(['id', 'number', 'deleted_at'])
            ->mapWithKeys(fn (Dossier $d) => [$d->id => ['number' => (string) $d->number, 'trashed' => $d->trashed()]])->all();
    }

    /**
     * $permission (its scope read on the dossier: own, das, all) reaches the
     * dossier $dossierId; false for an unknown id. $withTrashed: a dossier in
     * the trash counts too (reading its invoices), else it is never reached.
     */
    public static function allows(User $user, string $permission, string $dossierId, bool $withTrashed = false): bool
    {
        if (! Str::isUuid($dossierId)) {
            return false;
        }
        $dossier = ($withTrashed ? Dossier::withTrashed() : Dossier::query())->find($dossierId);

        return $dossier !== null && SessionsVisibility::allows($user, $permission, $dossier);
    }

    /**
     * Locks the row of the dossier (in the trash too) for the caller's
     * transaction: the invoicing serialises its drafts and validations of a
     * dossier on it, and with the writers of Sessions that lock it too
     * (fundings, enrolments, transitions). An unknown id locks nothing.
     *
     * @throws LogicException outside a transaction (the lock would be released at once)
     */
    public static function lockDossier(string $dossierId): void
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Billing::lockDossier() doit s\'exécuter dans une transaction.');
        }
        if (Str::isUuid($dossierId)) {
            Dossier::withTrashed()->whereKey($dossierId)->lockForUpdate()->first(['id']);
        }
    }

    /**
     * What the agreed fundings of these funders (entreprise fiches) amount
     * to, keyed by fiche: Σ amount HT in integer cents and the number of
     * dossiers, fundings « agreed » of dossiers out of the trash and not
     * cancelled (Finance › Financeurs). One query whatever their number.
     *
     * @param  list<string>  $organisationIds
     * @return array<string, array{agreed_cents: int, dossier_count: int}>
     */
    public static function agreedByFunders(array $organisationIds): array
    {
        $ids = array_values(array_unique(array_filter($organisationIds, fn (string $id) => Str::isUuid($id))));
        if ($ids === []) {
            return [];
        }

        return DB::table('fundings')
            ->join('dossiers', 'dossiers.id', '=', 'fundings.dossier_id')
            ->whereIn('fundings.funder_organisation_id', $ids)
            ->where('fundings.status', FundingStatus::Agreed->value)
            ->whereNull('dossiers.deleted_at')
            ->where('dossiers.status', '!=', DossierStatus::Cancelled->value)
            ->groupBy('fundings.funder_organisation_id')
            ->selectRaw('fundings.funder_organisation_id as funder, sum(fundings.amount) as total, count(distinct fundings.dossier_id) as dossiers')
            ->get()
            ->mapWithKeys(fn ($r) => [(string) $r->funder => ['agreed_cents' => Amounts::cents((string) $r->total), 'dossier_count' => (int) $r->dossiers]])
            ->all();
    }

    /**
     * The fundings of a funder (entreprise fiche) on dossiers out of the
     * trash, newest dossier first, at most $limit: dossier, state, amount HT
     * in cents, agreement number, whether it pays directly.
     *
     * @return list<array{id: string, dossier_id: string, dossier_number: string, dossier_status: string, status: string, status_label: string, amount_cents: int, agreement_number: ?string, agreed_on: ?string, pays_directly: bool}>
     */
    public static function fundingsOfFunder(string $organisationId, int $limit = 200): array
    {
        if (! Str::isUuid($organisationId)) {
            return [];
        }

        return Funding::query()
            ->join('dossiers', 'dossiers.id', '=', 'fundings.dossier_id')
            ->where('fundings.funder_organisation_id', $organisationId)
            ->whereNull('dossiers.deleted_at')
            ->orderByDesc('dossiers.created_at')->orderByDesc('fundings.created_at')
            ->limit($limit)
            ->get(['fundings.*', 'dossiers.number as dossier_number', 'dossiers.status as dossier_status'])
            ->map(fn (Funding $f) => [
                'id' => $f->id,
                'dossier_id' => $f->dossier_id,
                'dossier_number' => (string) $f->getAttribute('dossier_number'),
                'dossier_status' => (string) $f->getAttribute('dossier_status'),
                'status' => $f->status->value,
                'status_label' => $f->status->label(),
                'amount_cents' => Amounts::cents((string) $f->amount),
                'agreement_number' => $f->agreement_number,
                'agreed_on' => $f->agreed_on?->toDateString(),
                'pays_directly' => $f->pays_directly,
            ])->values()->all();
    }

    /**
     * The enrolments each of these fundings covers (public commitments of
     * Marches count their places on them), keyed by funding: the targeted
     * enrolment (enrolment_id, whatever its state); else the enrolments
     * not cancelled of the targeted line (dossier_line_id); else those of
     * the whole dossier. Fundings of a dossier in the trash and enrolments
     * of a session in the trash are left out. Two queries whatever the
     * number of fundings.
     *
     * @param  list<string>  $fundingIds
     * @return array<string, array{status: string, funder_organisation_id: ?string, dossier_id: string, enrolments: list<array{id: string, status: string, training_session_id: string}>}>
     */
    public static function fundingCoverage(array $fundingIds): array
    {
        $ids = array_values(array_unique(array_filter($fundingIds, fn (string $id) => Str::isUuid($id))));
        if ($ids === []) {
            return [];
        }
        $fundings = Funding::query()->join('dossiers', 'dossiers.id', '=', 'fundings.dossier_id')
            ->whereIn('fundings.id', $ids)->whereNull('dossiers.deleted_at')
            ->get(['fundings.id', 'fundings.status', 'fundings.funder_organisation_id', 'fundings.dossier_id', 'fundings.dossier_line_id', 'fundings.enrolment_id']);
        if ($fundings->isEmpty()) {
            return [];
        }
        $targeted = $fundings->pluck('enrolment_id')->filter()->values()->all();
        $lines = $fundings->whereNull('enrolment_id')->pluck('dossier_line_id')->filter()->values()->all();
        $dossiers = $fundings->whereNull('enrolment_id')->whereNull('dossier_line_id')->pluck('dossier_id')->values()->all();

        $enrolments = Enrolment::query()->join('training_sessions', 'training_sessions.id', '=', 'enrolments.training_session_id')
            ->whereNull('training_sessions.deleted_at')
            ->where(fn (Builder $q) => $q->whereIn('enrolments.id', $targeted)
                ->orWhere(fn (Builder $q) => $q->where('enrolments.status', '!=', EnrolmentStatus::Cancelled->value)
                    ->where(fn (Builder $q) => $q->whereIn('enrolments.dossier_line_id', $lines)->orWhereIn('enrolments.dossier_id', $dossiers))))
            ->orderBy('enrolments.id')
            ->get(['enrolments.id', 'enrolments.status', 'enrolments.training_session_id', 'enrolments.dossier_id', 'enrolments.dossier_line_id']);

        $coverage = [];
        foreach ($fundings as $funding) {
            $covered = $enrolments->filter(fn (Enrolment $e) => match (true) {
                $funding->enrolment_id !== null => $e->id === $funding->enrolment_id,
                $funding->dossier_line_id !== null => $e->dossier_line_id === $funding->dossier_line_id && $e->status !== EnrolmentStatus::Cancelled,
                default => $e->dossier_id === $funding->dossier_id && $e->status !== EnrolmentStatus::Cancelled,
            });
            $coverage[$funding->id] = [
                'status' => $funding->status->value,
                'funder_organisation_id' => $funding->funder_organisation_id,
                'dossier_id' => $funding->dossier_id,
                'enrolments' => $covered->map(fn (Enrolment $e) => ['id' => $e->id, 'status' => $e->status->value, 'training_session_id' => $e->training_session_id])->values()->all(),
            ];
        }

        return $coverage;
    }

    /**
     * The fundings of a dossier out of the trash (Marches shows them on the
     * dossier), oldest first: funder, type, amount HT in cents, state,
     * agreement number and the sessions of the enrolments each covers
     * (fundingCoverage()).
     *
     * @return list<array{id: string, funder_organisation_id: ?string, type_label: string, amount_cents: int, status: string, status_label: string, agreement_number: ?string, session_ids: list<string>}>
     */
    public static function fundingsOfDossier(string $dossierId): array
    {
        if (! Str::isUuid($dossierId) || ! Dossier::query()->whereKey($dossierId)->exists()) {
            return [];
        }
        $fundings = Funding::query()->where('dossier_id', $dossierId)->orderBy('created_at')->orderBy('id')->get();
        $types = ReferenceItem::withTrashed()->whereKey($fundings->pluck('funding_type_id')->unique()->all())->pluck('label', 'id');
        $coverage = self::fundingCoverage($fundings->pluck('id')->all());

        return $fundings->map(fn (Funding $f) => [
            'id' => $f->id,
            'funder_organisation_id' => $f->funder_organisation_id,
            'type_label' => (string) ($types[$f->funding_type_id] ?? ''),
            'amount_cents' => Amounts::cents((string) $f->amount),
            'status' => $f->status->value,
            'status_label' => $f->status->label(),
            'agreement_number' => $f->agreement_number,
            'session_ids' => array_values(array_unique(array_column($coverage[$f->id]['enrolments'] ?? [], 'training_session_id'))),
        ])->values()->all();
    }

    /**
     * Ids of the dossiers (in the trash too) where one of these people is
     * or was enrolled, whatever the state of the enrolment (the invoicing
     * names the trainees on a funder's invoice).
     *
     * @param  list<string>  $personIds
     * @return list<string>
     */
    public static function dossiersOfTrainees(array $personIds): array
    {
        $personIds = array_values(array_filter($personIds, fn (string $id) => Str::isUuid($id)));
        if ($personIds === []) {
            return [];
        }

        return Enrolment::query()->whereIn('person_id', $personIds)->whereNotNull('dossier_id')
            ->distinct()->pluck('dossier_id')->map(fn ($id) => (string) $id)->values()->all();
    }

    /**
     * @param  list<string>  $dossierIds
     * @return Collection<int, Enrolment>
     */
    private static function enrolmentsOf(array $dossierIds): Collection
    {
        return Enrolment::query()->whereIn('dossier_id', $dossierIds)
            ->whereIn('status', EnrolmentStatus::values(EnrolmentStatus::SHARING_THE_PRICE))
            ->orderBy('created_at')->orderBy('id')->get();
    }
}
