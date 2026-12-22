<?php

namespace App\Modules\Sessions\Planning;

use App\Modules\Core\Users\User;
use App\Modules\Sessions\Attendance\Attendance;
use App\Modules\Sessions\Attendance\AttendanceClosure;
use App\Modules\Sessions\Attendance\Months;
use App\Modules\Sessions\Attendance\Signing\AttendanceSignature;
use App\Modules\Sessions\Attendance\Signing\Halves;
use App\Modules\Sessions\Attendance\Signing\SignSlot;
use App\Modules\Sessions\Attendance\TraineeFollowUp;
use App\Modules\Sessions\Enrolments\Enrolment;
use App\Modules\Sessions\Modules\SessionModule;
use App\Modules\Sessions\Modules\SessionModules;
use App\Modules\Sessions\Permissions;
use App\Modules\Sessions\Public\Paperwork;
use App\Modules\Sessions\Resources\ClosurePeriods;
use App\Modules\Sessions\Sessions\TrainingSession;
use App\Modules\Sessions\SessionsVisibility;
use App\Modules\Sessions\Trainers\Trainer;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * The agenda of one trainee (enrolment) over a period of the « Suivi »
 * page: the séances of his individual planning (IndividualPlanning) and the
 * exempted ones of his session, each with his state (exempted, added, his
 * hours, his attendance, what blocks a change), his company days (an
 * apprentice: working days of his contract without any séance) and the
 * placements of his session. The reason of an adjustment only to who may
 * change the enrolment; attendance only to who may read it (as
 * TraineeFollowUp). A fixed number of queries whatever the period holds.
 */
final class IndividualAgenda
{
    /**
     * @return array<string, mixed>
     */
    public static function of(Enrolment $enrolment, PlanningPeriod $period, User $user, ?Trainer $asTrainer = null): array
    {
        $session = TrainingSession::withTrashed()->findOrFail($enrolment->training_session_id);
        $from = $period->from->toDateString();
        $to = $period->to->toDateString();
        $entered = $enrolment->entered_on?->toDateString();
        $left = $enrolment->left_on?->toDateString();
        // Trainer mode (« Mes apprenants »): attendance read, nothing changed, recording on his own séances only.
        $canEdit = $asTrainer === null && SessionsVisibility::allows($user, Permissions::SESSIONS_UPDATE, $session);
        $canAttendance = $asTrainer !== null || TraineeFollowUp::mayReadAttendance($session, $user);

        // His séances of the period (cancelled shown) and the exempted ones of his session.
        $his = collect(IndividualPlanning::seancesOf(collect([$enrolment]), $from, $to, withCancelled: true)[$enrolment->id] ?? [])
            ->keyBy(fn (PlannedSeance $p) => $p->seance->id);
        $exempted = Seance::query()->where('training_session_id', $session->id)
            ->whereBetween('date', [$from, $to])
            ->whereNotIn('id', $his->keys()->all())
            ->when($entered !== null, fn ($q) => $q->where('date', '>=', $entered))
            ->when($left !== null, fn ($q) => $q->where('date', '<=', $left))
            ->get();
        $seances = $his->map(fn (PlannedSeance $p) => $p->seance)->values()->merge($exempted)
            ->sortBy(fn (Seance $s) => $s->date->toDateString().' '.$s->starts_at.' '.$s->id)->values();

        $adjustments = IndividualPlanning::adjustmentsOf($enrolment->id);
        $bySeance = $adjustments->whereNotNull('seance_id')->keyBy('seance_id');
        $modulesExempted = $adjustments->where('kind', EnrolmentAdjustment::EXEMPT_MODULE)->pluck('session_module_id')->flip();
        $marks = Attendance::query()->where('enrolment_id', $enrolment->id)->whereIn('seance_id', $seances->pluck('id')->all())
            ->pluck('status', 'seance_id');
        // His online signatures over the period (one query): a signed half-day locks its séances as an attendance does.
        $signed = SignSlot::query()->whereBetween('date', [$from, $to])
            ->whereIn('id', AttendanceSignature::query()->where('enrolment_id', $enrolment->id)->select('slot_id'))
            ->get(['training_session_id', 'date', 'half'])
            ->mapWithKeys(fn (SignSlot $slot) => [$slot->training_session_id.'|'.$slot->date->toDateString().'|'.$slot->half => true]);
        $closed = AttendanceClosure::query()->whereIn('training_session_id', $seances->pluck('training_session_id')->unique()->values()->all())
            ->whereNotNull('closed_at')->get(['training_session_id', 'month'])
            ->mapWithKeys(fn (AttendanceClosure $c) => [$c->training_session_id.'|'.Months::key($c->month) => true]);
        $labels = PlanningRows::sessionLabels(TrainingSession::withTrashed()
            ->whereKey($seances->pluck('training_session_id')->unique()->reject(fn ($id) => $id === $session->id)->values()->all())->get());

        $rows = collect(PlanningRows::rows(new \Illuminate\Database\Eloquent\Collection($seances->all()), $user, false))->keyBy('id');
        $mayRecord = $asTrainer !== null && $user->can(Permissions::ATTENDANCE_MANAGE);
        $now = CarbonImmutable::now('Europe/Paris');
        $out = $seances->map(function (Seance $s) use ($rows, $his, $bySeance, $modulesExempted, $marks, $signed, $closed, $labels, $canEdit, $canAttendance, $asTrainer, $mayRecord, $now): array {
            $planned = $his->get($s->id);
            $adjustment = $bySeance->get($s->id);
            $kind = $planned === null ? 'exempted' : ($planned->added ? 'added' : 'normal');
            $mark = $marks->get($s->id);
            $locked = match (true) {
                $s->isCancelled() => 'cancelled',
                isset($closed[$s->training_session_id.'|'.$s->date->format('Y-m')]) => 'closed',
                $mark !== null, collect(Halves::of($s->start(), $s->end()))
                    ->contains(fn (string $half) => isset($signed[$s->training_session_id.'|'.$s->date->toDateString().'|'.$half])) => 'attendance',
                default => null,
            };

            $row = $rows[$s->id];
            if ($asTrainer !== null) {
                $row['session']['href'] = null;
                // can_attendance already holds the endpoints' scope check (PlanningRows).
                $row['can_attendance'] = $row['can_attendance'] && $mayRecord && $s->trainer_id === $asTrainer->id && ! $s->isCancelled()
                    && $s->endsAtInstant()->lessThanOrEqualTo($now)
                    && ! isset($closed[$s->training_session_id.'|'.$s->date->format('Y-m')]);
            }

            return [...$row, 'individual' => [
                'kind' => $kind,
                'own_hours' => $adjustment?->hasOwnHours() ?? false,
                'start' => $planned->start ?? $s->start(),
                'end' => $planned->end ?? $s->end(),
                'module_exempted' => $kind === 'exempted' && isset($modulesExempted[$s->session_module_id]),
                'adjustment_id' => $adjustment?->id,
                'reason' => $canEdit ? $adjustment?->reason : null,
                'attendance' => $canAttendance ? $mark : null,
                'locked' => $locked,
                'session_label' => $kind === 'added' ? ($labels[$s->training_session_id] ?? null) : null,
            ]];
        })->values()->all();

        $base = SessionModules::minutesOf($enrolment->planned_hours_base ?? $enrolment->planned_hours ?? $session->planned_hours) ?? 0;
        $plannedMinutes = SessionModules::minutesOf($enrolment->planned_hours ?? $session->planned_hours) ?? 0;

        return [
            'enrolment_id' => $enrolment->id,
            'period' => $period->toArray(),
            ...$period->shading(),
            'seances' => $out,
            'company_days' => self::companyDays($enrolment, $from, $to, $seances),
            'placements' => self::placements($session, $enrolment, $from, $to),
            'hours' => [
                'planned' => SessionModules::label($plannedMinutes),
                'base' => SessionModules::label($base),
                'base_differs' => $base !== $plannedMinutes,
            ],
            'can_edit' => $canEdit,
            'can_attendance' => $canAttendance,
            'modules' => SessionModule::query()->where('training_session_id', $session->id)->orderBy('position')->orderBy('id')->get()
                ->map(fn (SessionModule $m) => [
                    'id' => $m->id,
                    'title' => $m->title,
                    'planned' => $m->planned_minutes === null ? SessionModules::UNDEFINED : SessionModules::label($m->planned_minutes),
                    'exempted' => isset($modulesExempted[$m->id]),
                    'adjustment_id' => $adjustments->where('kind', EnrolmentAdjustment::EXEMPT_MODULE)->firstWhere('session_module_id', $m->id)?->id,
                ])->values()->all(),
        ];
    }

    /**
     * An apprentice's working days of the period, within his contract and
     * his stay, on which he has no séance at all (exempted and cancelled
     * ones included: such a day is not a company day).
     *
     * @param  Collection<int, Seance>  $seances
     * @return list<string>
     */
    private static function companyDays(Enrolment $enrolment, string $from, string $to, Collection $seances): array
    {
        $contract = Paperwork::alternance($enrolment->dossier_id);
        if ($contract === null) {
            return [];
        }
        $start = max($from, $contract['starts_on'], $enrolment->entered_on?->toDateString() ?? $from);
        $end = min($to, $contract['ends_on'], $enrolment->left_on?->toDateString() ?? $to);
        $busy = $seances->map(fn (Seance $s) => $s->date->toDateString())->flip();

        return array_values(array_filter(
            WorkingDays::between($start, $end, ClosurePeriods::between(WorkingDays::day($from), WorkingDays::day($to))),
            fn (string $day) => ! isset($busy[$day]),
        ));
    }

    /**
     * The placements of his session over the period, at his dates.
     *
     * @return list<array{from: string, to: string, label: string}>
     */
    private static function placements(TrainingSession $session, Enrolment $enrolment, string $from, string $to): array
    {
        return PlacementPeriod::query()->with('hosts')->where('training_session_id', $session->id)->visibleTo($enrolment->id)->orderBy('starts_on')->get()
            ->map(fn (PlacementPeriod $p) => [...PlacementPeriods::datesFor($p, $enrolment->id), 'label' => $p->label])
            ->filter(fn (array $p) => $p['from'] <= $to && $p['to'] >= $from)
            ->values()->all();
    }
}
