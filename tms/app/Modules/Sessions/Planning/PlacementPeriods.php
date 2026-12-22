<?php

namespace App\Modules\Sessions\Planning;

use App\Exceptions\UserFacingHttpException;
use App\Modules\Crm\Public\Fiches;
use App\Modules\Sessions\Attendance\Attendance;
use App\Modules\Sessions\Booklets\FollowUpEvaluation;
use App\Modules\Sessions\Booklets\FollowUpPage;
use App\Modules\Sessions\Enrolments\Enrolment;
use App\Modules\Sessions\Enrolments\EnrolmentStatus;
use App\Modules\Sessions\Sessions\TrainingSession;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * The placement periods (stages en entreprise) of a session: common dates
 * within the session's, a label; per trainee (enrolment of the session) a
 * host entreprise of the CRM (Crm\Public\Fiches, out of the trash when
 * chosen; a host put in the trash later stays shown « (supprimée) »), a
 * tutor (a person of the CRM, same rule) and own dates that replace the
 * common ones for him (spec § 4 bis 13). A period whose placement booklet is
 * begun no longer goes (spec livrets § 11 bis 3).
 */
final class PlacementPeriods
{
    public const BOOKLET_BEGUN = 'Ce stage a un livret commencé : il ne se supprime plus.';

    public const UNKNOWN_PERSON = 'Personne introuvable.';

    public const INDIVIDUAL = 'Ce stage est propre à un stagiaire : modifiez-le depuis sa fenêtre de stage.';

    public const NOT_ENROLLED = 'Ce stagiaire n\'est plus inscrit à la session.';

    public const TUTOR_SIGNED = 'Le tuteur a signé le livret de ce stage : l\'entreprise et le tuteur ne changent plus.';

    /**
     * @param  array<string, mixed>  $data  starts_on, ends_on, label
     *
     * @throws ValidationException
     */
    public static function save(TrainingSession $session, array $data, ?PlacementPeriod $period = null): PlacementPeriod
    {
        Seances::assertSessionOpen($session);
        if ($period?->isIndividual()) {
            throw new UserFacingHttpException(409, self::INDIVIDUAL);
        }
        $data = self::validPeriod($session, $data);

        return DB::transaction(function () use ($session, $data, $period): PlacementPeriod {
            $held = TrainingSession::withTrashed()->lockForUpdate()->findOrFail($session->id);
            $period ??= new PlacementPeriod(['training_session_id' => $session->id]);
            $period->fill(['starts_on' => $data['starts_on'], 'ends_on' => $data['ends_on'], 'label' => $data['label']])->save();
            SessionEnd::settle($held);

            return $period;
        });
    }

    /**
     * Dates and label of a period, trimmed and checked against the session.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    private static function validPeriod(TrainingSession $session, array $data): array
    {
        $data = self::trimmed($data, ['starts_on', 'ends_on', 'label']);
        $start = $session->starts_on->toDateString();
        $latest = SessionEnd::latest($session);
        $validator = Validator::make($data, [
            'starts_on' => ['bail', 'required', 'date_format:Y-m-d'],
            'ends_on' => ['bail', 'required', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'label' => ['required', 'string', 'max:120'],
        ], [
            'starts_on.required' => 'Indiquez la date de début.',
            'starts_on.*' => 'Date de début invalide.',
            'ends_on.required' => 'Indiquez la date de fin.',
            'ends_on.after_or_equal' => 'La date de fin doit être postérieure ou égale à la date de début.',
            'ends_on.*' => 'Date de fin invalide.',
            'label.required' => 'Indiquez l\'intitulé du stage.',
            'label.*' => 'L\'intitulé ne doit pas dépasser 120 caractères.',
        ]);
        $validator->after(function ($v) use ($data, $start, $latest): void {
            // Beyond the end, the session goes on (SessionEnd).
            foreach (['starts_on', 'ends_on'] as $key) {
                if ($v->errors()->has($key) || ! is_string($data[$key])) {
                    continue;
                }
                if ($data[$key] < $start) {
                    $v->errors()->add($key, 'Le stage ne peut pas précéder le début de la session ('.Conflicts::french($start).').');
                } elseif ($data[$key] > $latest) {
                    $v->errors()->add($key, 'Le stage est trop loin du début de la session (au plus tard le '.Conflicts::french($latest).').');
                }
            }
        });
        $validator->validate();

        return $data;
    }

    /**
     * An extra placement of one trainee (stage individuel): dates and label
     * like a period, entreprise and tutor like a placement (the tutor kept
     * as is when the key is not sent). The enrolment must still be live.
     *
     * @param  array<string, mixed>  $data  starts_on, ends_on, label, organisation_id, tutor_person_id
     *
     * @throws ValidationException
     */
    public static function saveIndividual(TrainingSession $session, Enrolment $enrolment, array $data, ?PlacementPeriod $period = null): PlacementPeriod
    {
        Seances::assertSessionOpen($session);
        if (in_array($enrolment->status, [EnrolmentStatus::Cancelled, EnrolmentStatus::Waitlisted], true)) {
            throw ValidationException::withMessages(['enrolment' => self::NOT_ENROLLED]);
        }
        $current = $period?->hosts()->first();
        $tutorSent = array_key_exists('tutor_person_id', $data);
        $host = self::trimmed($data, ['organisation_id', 'tutor_person_id']);
        if (! $tutorSent) {
            $host['tutor_person_id'] = $current?->tutor_person_id;
        }
        $dates = self::validPeriod($session, $data);
        self::validateHost([...$host, 'starts_on' => null, 'ends_on' => null], $current);

        return DB::transaction(function () use ($session, $enrolment, $period, $dates, $host, $current): PlacementPeriod {
            $held = TrainingSession::withTrashed()->lockForUpdate()->findOrFail($session->id);
            if ($period !== null && ($host['organisation_id'] !== $current?->organisation_id || $host['tutor_person_id'] !== $current?->tutor_person_id)) {
                self::assertTutorUnsigned($period, $enrolment);
            }
            $period ??= new PlacementPeriod(['training_session_id' => $session->id, 'enrolment_id' => $enrolment->id]);
            $period->fill(['starts_on' => $dates['starts_on'], 'ends_on' => $dates['ends_on'], 'label' => $dates['label']])->save();
            ($current ?? new PlacementPeriodHost(['placement_period_id' => $period->id, 'enrolment_id' => $enrolment->id]))
                ->fill(['organisation_id' => $host['organisation_id'], 'tutor_person_id' => $host['tutor_person_id'], 'starts_on' => null, 'ends_on' => null])
                ->save();
            SessionEnd::settle($held);

            return $period;
        });
    }

    /** Exempts the trainee of an extra placement from the séances of his session during it; returns how many. */
    public static function exemptIndividual(PlacementPeriod $period): int
    {
        self::assertOpen($period);
        $enrolment = Enrolment::query()->findOrFail($period->enrolment_id);

        return app(IndividualPlanningWriter::class)->exemptRange($enrolment, $period->starts_on->toDateString(), $period->ends_on->toDateString(), 'Stage : '.$period->label)->done;
    }

    public static function delete(PlacementPeriod $period): void
    {
        self::assertOpen($period);
        DB::transaction(function () use ($period): void {
            $held = TrainingSession::withTrashed()->lockForUpdate()->findOrFail($period->training_session_id);
            PlacementPeriod::query()->whereKey($period->id)->lockForUpdate()->first();
            $pages = FollowUpPage::query()->where('part', FollowUpPage::PLACEMENT)->where('placement_period_id', $period->id)->lockForUpdate()->get();
            if ($pages->contains(fn (FollowUpPage $p) => $p->hasContent())
                || FollowUpEvaluation::query()->where('side', FollowUpPage::PLACEMENT)->where('placement_period_id', $period->id)->exists()) {
                throw new UserFacingHttpException(409, self::BOOKLET_BEGUN);
            }
            // Empty pages (opened, never typed) go with the period, their links too (cascade).
            $pages->each(fn (FollowUpPage $p) => $p->delete());
            $period->hosts()->get()->each(fn (PlacementPeriodHost $h) => $h->delete());
            $period->delete();
            SessionEnd::settle($held);
        });
    }

    /**
     * The placement of one trainee: host entreprise and tutor (optional; the
     * tutor is kept as is when the key is not sent) and own dates (both or
     * none, any day: they replace the common ones).
     *
     * @param  array<string, mixed>  $data  organisation_id, tutor_person_id, starts_on, ends_on
     *
     * @throws ValidationException
     */
    public static function setHost(PlacementPeriod $period, Enrolment $enrolment, array $data): PlacementPeriodHost
    {
        self::assertCommon($period);
        $tutorSent = array_key_exists('tutor_person_id', $data);
        $data = self::trimmed($data, ['organisation_id', 'tutor_person_id', 'starts_on', 'ends_on']);
        $current = PlacementPeriodHost::query()->where('placement_period_id', $period->id)->where('enrolment_id', $enrolment->id)->first();
        if (! $tutorSent) {
            $data['tutor_person_id'] = $current?->tutor_person_id;
        }
        self::validateHost($data, $current);

        return DB::transaction(function () use ($period, $enrolment, $data, $current): PlacementPeriodHost {
            if ($data['organisation_id'] !== $current?->organisation_id || $data['tutor_person_id'] !== $current?->tutor_person_id) {
                self::assertTutorUnsigned($period, $enrolment);
            }
            $host = $current ?? new PlacementPeriodHost(['placement_period_id' => $period->id, 'enrolment_id' => $enrolment->id]);
            $host->fill([
                'organisation_id' => $data['organisation_id'], 'tutor_person_id' => $data['tutor_person_id'],
                'starts_on' => $data['starts_on'], 'ends_on' => $data['ends_on'],
            ])->save();

            return $host;
        });
    }

    /**
     * @param  array<string, mixed>  $data  organisation_id, tutor_person_id, starts_on, ends_on (trimmed)
     *
     * @throws ValidationException
     */
    private static function validateHost(array $data, ?PlacementPeriodHost $current): void
    {
        $validator = Validator::make($data, [
            'organisation_id' => ['bail', 'nullable', 'uuid'],
            'tutor_person_id' => ['bail', 'nullable', 'uuid'],
            'starts_on' => ['bail', 'nullable', 'required_with:ends_on', 'date_format:Y-m-d'],
            'ends_on' => ['bail', 'nullable', 'required_with:starts_on', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
        ], [
            'organisation_id.*' => 'Entreprise introuvable.',
            'tutor_person_id.*' => self::UNKNOWN_PERSON,
            'starts_on.required_with' => 'Indiquez la date de début du stage du stagiaire.',
            'starts_on.*' => 'Date de début invalide.',
            'ends_on.required_with' => 'Indiquez la date de fin du stage du stagiaire.',
            'ends_on.after_or_equal' => 'La date de fin doit être postérieure ou égale à la date de début.',
            'ends_on.*' => 'Date de fin invalide.',
        ]);
        $validator->after(function ($v) use ($data, $current): void {
            $id = $data['organisation_id'];
            // The host kept as is may be in the trash meanwhile; a new one must be live.
            if (! $v->errors()->has('organisation_id') && is_string($id) && $id !== $current?->organisation_id
                && app(Fiches::class)->organisation($id) === null) {
                $v->errors()->add('organisation_id', 'Entreprise introuvable.');
            }
            $tutor = $data['tutor_person_id'];
            if (! $v->errors()->has('tutor_person_id') && is_string($tutor) && $tutor !== $current?->tutor_person_id
                && app(Fiches::class)->person($tutor) === null) {
                $v->errors()->add('tutor_person_id', self::UNKNOWN_PERSON);
            }
        });
        $validator->validate();
    }

    public static function removeHost(PlacementPeriod $period, Enrolment $enrolment): void
    {
        self::assertCommon($period);
        DB::transaction(function () use ($period, $enrolment): void {
            self::assertTutorUnsigned($period, $enrolment);
            PlacementPeriodHost::query()->where('placement_period_id', $period->id)
                ->where('enrolment_id', $enrolment->id)->get()->each(fn (PlacementPeriodHost $h) => $h->delete());
        });
    }

    /**
     * Once the tutor signed the trainee's page of this placement (online or
     * on paper), its entreprise and tutor are those of the signed booklet:
     * 409. The page is locked, serialised with its signature.
     */
    private static function assertTutorUnsigned(PlacementPeriod $period, Enrolment $enrolment): void
    {
        $signed = FollowUpPage::query()->where('part', FollowUpPage::PLACEMENT)->where('placement_period_id', $period->id)
            ->where('dossier_id', $enrolment->dossier_id)->where('person_id', $enrolment->person_id)
            ->lockForUpdate()->get()
            ->contains(fn (FollowUpPage $p) => $p->tutor_signed_at !== null || $p->tutor_paper);
        if ($signed) {
            throw new UserFacingHttpException(409, self::TUTOR_SIGNED);
        }
    }

    /**
     * The séances of the group planned on the common dates of the placement
     * that can still be cancelled: not cancelled, nothing entered (attendance,
     * signature), month open. Offered to cancel, never cancelled alone.
     *
     * @return Collection<int, Seance>
     */
    public static function seancesDuring(PlacementPeriod $period): Collection
    {
        if ($period->isIndividual()) {
            return collect();
        }
        $session = TrainingSession::withTrashed()->findOrFail($period->training_session_id);

        return Seance::query()->where('training_session_id', $period->training_session_id)->where('status', '<>', Seance::CANCELLED)
            ->whereBetween('date', [$period->starts_on->toDateString(), $period->ends_on->toDateString()])
            ->orderBy('date')->orderBy('starts_at')->get()
            ->reject(fn (Seance $s) => Seances::hasAttendance($s->id) || ! Seances::isMonthOpen($session, $s->date->toDateString()))
            ->values();
    }

    /** Cancels the séances of seancesDuring(), each in its own transaction; returns how many. */
    public static function cancelSeancesDuring(PlacementPeriod $period): int
    {
        self::assertCommon($period);
        $seances = app(Seances::class);

        return $seances->batched($period->training_session_id, function () use ($seances, $period): int {
            $count = 0;
            foreach (self::seancesDuring($period) as $seance) {
                $seances->cancel($seance, 'Stage en entreprise : '.$period->label);
                $count++;
            }

            return $count;
        });
    }

    /**
     * Exempts a trainee with own dates from the séances of his session on
     * those dates (the group keeps them); returns how many.
     */
    public static function exemptOwnDates(PlacementPeriod $period, Enrolment $enrolment): int
    {
        self::assertCommon($period);
        $host = PlacementPeriodHost::query()->where('placement_period_id', $period->id)->where('enrolment_id', $enrolment->id)->first();
        if ($host?->starts_on === null || $host->ends_on === null) {
            return 0;
        }

        return app(IndividualPlanningWriter::class)->exemptRange($enrolment, $host->starts_on->toDateString(), $host->ends_on->toDateString(), 'Stage : '.$period->label)->done;
    }

    /**
     * Per enrolment with own dates (or an extra placement of his own), how
     * many séances of his placement he is still expected at (what
     * exemptOwnDates / exemptIndividual would exempt), batched.
     *
     * @param  Collection<int, PlacementPeriod>  $periods  hosts loaded
     * @return array<string, int> "<period id>|<enrolment id>" => count
     */
    private static function ownSeancesCounts(TrainingSession $session, Collection $periods): array
    {
        $ranges = [];
        foreach ($periods as $period) {
            if ($period->isIndividual()) {
                $ranges[] = [$period->id, (string) $period->enrolment_id, $period->starts_on->toDateString(), $period->ends_on->toDateString()];

                continue;
            }
            foreach ($period->hosts as $h) {
                if ($h->starts_on !== null && $h->ends_on !== null) {
                    $ranges[] = [$period->id, $h->enrolment_id, $h->starts_on->toDateString(), $h->ends_on->toDateString()];
                }
            }
        }
        if ($ranges === []) {
            return [];
        }
        $seances = Seance::query()->where('training_session_id', $session->id)->where('status', '<>', Seance::CANCELLED)
            ->whereBetween('date', [min(array_column($ranges, 2)), max(array_column($ranges, 3))])
            ->get(['id', 'date', 'session_module_id']);
        $enrolmentIds = array_values(array_unique(array_column($ranges, 1)));
        $adjustments = EnrolmentAdjustment::query()->whereIn('enrolment_id', $enrolmentIds)
            ->whereIn('kind', [EnrolmentAdjustment::EXEMPT_SEANCE, EnrolmentAdjustment::EXEMPT_MODULE])->get(['enrolment_id', 'kind', 'seance_id', 'session_module_id']);
        $entered = Attendance::query()->whereIn('enrolment_id', $enrolmentIds)->whereIn('seance_id', $seances->pluck('id')->all())
            ->get(['enrolment_id', 'seance_id'])->map(fn ($a) => $a->enrolment_id.'|'.$a->seance_id)->flip();
        $open = [];
        $out = [];
        foreach ($ranges as [$periodId, $enrolmentId, $from, $to]) {
            $mine = $adjustments->where('enrolment_id', $enrolmentId);
            $exempted = $mine->where('kind', EnrolmentAdjustment::EXEMPT_SEANCE)->pluck('seance_id')->flip();
            $modules = $mine->where('kind', EnrolmentAdjustment::EXEMPT_MODULE)->pluck('session_module_id')->flip();
            $out[$periodId.'|'.$enrolmentId] = $seances->filter(function (Seance $s) use ($enrolmentId, $from, $to, $exempted, $modules, $entered, $session, &$open): bool {
                $date = $s->date->toDateString();
                $month = substr($date, 0, 7);

                return $date >= $from && $date <= $to
                    && ! isset($exempted[$s->id]) && ! isset($modules[$s->session_module_id]) && ! isset($entered[$enrolmentId.'|'.$s->id])
                    && ($open[$month] ??= Seances::isMonthOpen($session, $date));
            })->count();
        }

        return $out;
    }

    /**
     * The dates of the placement for one trainee: his own, else the common ones.
     *
     * @return array{from: string, to: string}
     */
    public static function datesFor(PlacementPeriod $period, string $enrolmentId): array
    {
        $host = $period->relationLoaded('hosts')
            ? $period->hosts->firstWhere('enrolment_id', $enrolmentId)
            : PlacementPeriodHost::query()->where('placement_period_id', $period->id)->where('enrolment_id', $enrolmentId)->first();

        return $host !== null && $host->starts_on !== null && $host->ends_on !== null
            ? ['from' => $host->starts_on->toDateString(), 'to' => $host->ends_on->toDateString()]
            : ['from' => $period->starts_on->toDateString(), 'to' => $period->ends_on->toDateString()];
    }

    /**
     * The placements of the « Planning » tab: each common period with its
     * trainees (enrolments of the session but cancelled and waitlisted
     * ones), their host, tutor (whether his fiche has an e-mail), dates and
     * extra placements of their own.
     *
     * @return list<array<string, mixed>>
     */
    public static function rows(TrainingSession $session): array
    {
        return self::planning($session)['periods'];
    }

    /**
     * rows() and, when the session has no common period, its trainees with
     * their extra placements (individuals; else []), in one read.
     *
     * @return array{periods: list<array<string, mixed>>, individuals: list<array{enrolment_id: string, trainee: string, extra: list<array<string, mixed>>}>, trainees: list<array{value: string, label: string}>}
     */
    public static function planning(TrainingSession $session): array
    {
        $all = PlacementPeriod::query()->with('hosts')->where('training_session_id', $session->id)->orderBy('starts_on')->orderBy('id')->get();
        $periods = $all->whereNull('enrolment_id')->values();
        $enrolments = Enrolment::query()->where('training_session_id', $session->id)
            ->whereNotIn('status', EnrolmentStatus::values([EnrolmentStatus::Cancelled, EnrolmentStatus::Waitlisted]))
            ->get(['id', 'person_id', 'status']);
        $live = $enrolments->pluck('id')->flip();
        $individual = $all->filter(fn (PlacementPeriod $p) => $p->enrolment_id !== null && isset($live[$p->enrolment_id]))->groupBy('enrolment_id');
        if ($enrolments->isEmpty() && $periods->isEmpty()) {
            return ['periods' => [], 'individuals' => [], 'trainees' => []];
        }
        $fiches = app(Fiches::class);
        $shown = $periods->concat($individual->flatten(1));
        $allHosts = $shown->flatMap(fn (PlacementPeriod $p) => $p->hosts);
        $tutorIds = $allHosts->pluck('tutor_person_id')->filter()->map(fn ($id) => (string) $id)->all();
        $people = $fiches->personLabels([...$enrolments->pluck('person_id')->map(fn ($id) => (string) $id)->all(), ...$tutorIds]);
        $emails = $fiches->personEmails($tutorIds);
        $hosts = $fiches->organisationLabels($allHosts->pluck('organisation_id')->filter()->map(fn ($id) => (string) $id)->all());
        $own = self::ownSeancesCounts($session, $shown);
        $host = function (?PlacementPeriodHost $h) use ($hosts): ?array {
            $organisation = $h?->organisation_id === null ? null : ($hosts[$h->organisation_id] ?? null);

            return $organisation === null ? null : [
                'id' => $h->organisation_id,
                'label' => $organisation['label'].($organisation['trashed'] ? ' (supprimée)' : ''),
                'trashed' => $organisation['trashed'],
            ];
        };
        $extra = fn (Enrolment $e): array => ($individual[$e->id] ?? collect())->map(fn (PlacementPeriod $p) => [
            'id' => $p->id,
            'label' => $p->label,
            'starts_on' => $p->starts_on->toDateString(),
            'ends_on' => $p->ends_on->toDateString(),
            'host' => $host($p->hosts->first()),
            'tutor' => self::tutor($p->hosts->first()?->tutor_person_id, $people, $emails),
            'seances_during' => $own[$p->id.'|'.$e->id] ?? 0,
        ])->values()->all();
        $trainee = fn (Enrolment $e): string => $people[$e->person_id]['label'] ?? 'Personne introuvable';

        if ($periods->isEmpty()) {
            // Only the trainees with a stage are listed; the others are offered to « Ajouter un stage ».
            return [
                'periods' => [],
                'individuals' => $enrolments->filter(fn (Enrolment $e) => isset($individual[$e->id]))->map(fn (Enrolment $e) => [
                    'enrolment_id' => $e->id, 'trainee' => $trainee($e), 'extra' => $extra($e),
                ])->sortBy('trainee')->values()->all(),
                'trainees' => $enrolments->map(fn (Enrolment $e) => ['value' => $e->id, 'label' => $trainee($e)])->sortBy('label')->values()->all(),
            ];
        }

        return ['periods' => $periods->map(fn (PlacementPeriod $p) => [
            'id' => $p->id,
            'label' => $p->label,
            'starts_on' => $p->starts_on->toDateString(),
            'ends_on' => $p->ends_on->toDateString(),
            'seances_during' => self::seancesDuring($p)->count(),
            'trainees' => $enrolments->map(function (Enrolment $e) use ($p, $people, $emails, $own, $host, $extra, $trainee): array {
                $h = $p->hosts->firstWhere('enrolment_id', $e->id);
                $dates = self::datesFor($p, $e->id);

                return [
                    'enrolment_id' => $e->id,
                    'trainee' => $trainee($e),
                    'host' => $host($h),
                    'tutor' => self::tutor($h?->tutor_person_id, $people, $emails),
                    'from' => $dates['from'],
                    'to' => $dates['to'],
                    'own_dates' => $h?->starts_on !== null,
                    'seances_during' => $own[$p->id.'|'.$e->id] ?? 0,
                    'extra' => $extra($e),
                ];
            })->sortBy('trainee')->values()->all(),
        ])->values()->all(), 'individuals' => [], 'trainees' => []];
    }

    /**
     * @param  array<string, array{label: string, trashed: bool}>  $people
     * @param  array<string, string|null>  $emails
     * @return array{id: string, label: string, email: bool}|null
     */
    public static function tutor(?string $personId, array $people, array $emails): ?array
    {
        if ($personId === null) {
            return null;
        }
        $person = $people[$personId] ?? null;
        $email = $emails[$personId] ?? null;

        return [
            'id' => $personId,
            'label' => $person === null ? 'Personne introuvable' : $person['label'].($person['trashed'] ? ' (supprimée)' : ''),
            'email' => is_string($email) && filter_var(trim($email), FILTER_VALIDATE_EMAIL) !== false,
        ];
    }

    /** A common period only, of a session still open (409 otherwise). */
    private static function assertCommon(PlacementPeriod $period): void
    {
        if ($period->isIndividual()) {
            throw new UserFacingHttpException(409, self::INDIVIDUAL);
        }
        self::assertOpen($period);
    }

    /** A placement of a cancelled session no longer changes (409). */
    private static function assertOpen(PlacementPeriod $period): void
    {
        Seances::assertSessionOpen(TrainingSession::withTrashed()->findOrFail($period->training_session_id));
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<string>  $keys
     * @return array<string, mixed>
     */
    private static function trimmed(array $data, array $keys): array
    {
        $out = [];
        foreach ($keys as $key) {
            $value = $data[$key] ?? null;
            if (is_string($value)) {
                $value = trim($value);
                $value = $value === '' ? null : $value;
            }
            $out[$key] = $value;
        }

        return $out;
    }
}
