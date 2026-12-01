<?php

use App\Modules\Core\Access\AccessScope;
use App\Modules\Core\Access\Role;
use App\Modules\Core\Users\User;
use App\Modules\Sessions\Attendance\AttendanceClosure;
use App\Modules\Sessions\Attendance\Attendances;
use App\Modules\Sessions\Attendance\TraineeFollowUp;
use App\Modules\Sessions\Modules\SessionModule;
use App\Modules\Sessions\Permissions;
use App\Modules\Sessions\Planning\IndividualAgenda;
use App\Modules\Sessions\Planning\IndividualPlanningWriter as Writer;
use App\Modules\Sessions\Planning\PlanningPeriod;
use App\Modules\Sessions\Planning\Seances;
use App\Modules\Sessions\Trainers\Trainers;
use Carbon\CarbonImmutable;

require_once __DIR__.'/Support/lot2a.php';
require_once __DIR__.'/Support/planning.php';
require_once __DIR__.'/Support/attendance.php';
require_once __DIR__.'/Support/signing.php';

beforeEach(function () {
    plSetUp();
    sgNow('2026-09-15 12:00');
});

afterEach(fn () => CarbonImmutable::setTestNow());

/**
 * A trainer, a session with his past séance (8th), another trainer's past séance (9th)
 * and his future séance (20th), Léa enrolled and present on the 8th.
 *
 * @return array<string, mixed>
 */
function tfSetUp(): array
{
    $user = userWithRole(Role::Formateur);
    $trainer = Trainers::forUser($user) ?? Trainers::ensureForUser($user);
    $session = plSession();
    $module = plModule($session);
    $own = plSeance($module, '2026-09-08', '09:00', '12:00', ['trainer_id' => $trainer->id]);
    $other = plSeance($module, '2026-09-09', '09:00', '12:00', ['trainer_id' => plTrainer('Autre')->id]);
    $future = plSeance($module, '2026-09-20', '09:00', '12:00', ['trainer_id' => $trainer->id]);
    $lea = atEnrol($session, 'Durand');
    test()->actingAs(atManager());
    app(Attendances::class)->record($own, $lea->id, 'present', null, null);
    app(Attendances::class)->record($other, $lea->id, 'absent', null, null);

    return compact('user', 'trainer', 'session', 'own', 'other', 'future', 'lea');
}

/** Manages the attendance and may change the sessions. */
function tfEditor(): User
{
    return userWithPermissions([
        Permissions::SESSIONS_VIEW, Permissions::SESSIONS_UPDATE, Permissions::SEANCES_VIEW, Permissions::SEANCES_MANAGE,
        Permissions::ATTENDANCE_MANAGE, Permissions::ATTENDANCE_CLOSE,
    ]);
}

function tfRows(array $follow): array
{
    return collect($follow['seances'])->keyBy('id')->all();
}

it('shows every attendance to the trainer, recording only his séances', function () {
    ['user' => $user, 'trainer' => $trainer, 'own' => $own, 'other' => $other, 'future' => $future, 'lea' => $lea] = tfSetUp();

    $follow = TraineeFollowUp::forEnrolment($lea, $user, $trainer);
    $rows = tfRows($follow);

    expect($rows[$own->id]['can_record'])->toBeTrue()
        ->and($rows[$own->id]['attendance']['status'])->toBe('present')
        ->and($rows[$other->id]['attendance']['status'])->toBe('absent')
        ->and($rows[$other->id]['can_record'])->toBeFalse()
        ->and($rows[$future->id]['can_record'])->toBeFalse()
        ->and($follow)->toHaveKeys(['hours', 'signatures'])
        ->and($follow['session']['href'])->toBeNull();

    $agenda = collect(IndividualAgenda::of($lea, PlanningPeriod::of('month', CarbonImmutable::parse('2026-09-15')), $user, $trainer)['seances'])->keyBy('id');
    expect($agenda[$own->id]['can_attendance'])->toBeTrue()
        ->and($agenda[$other->id]['can_attendance'])->toBeFalse()
        ->and($agenda[$other->id]['individual']['attendance'])->toBe('absent');
});

it('never records on a closed month or a cancelled séance', function () {
    ['user' => $user, 'trainer' => $trainer, 'session' => $session, 'own' => $own, 'lea' => $lea] = tfSetUp();
    $module = $own->session_module_id;
    $cancelled = plSeance(SessionModule::query()->findOrFail($module), '2026-09-10', '09:00', '12:00', ['trainer_id' => $trainer->id]);
    app(Seances::class)->cancel($cancelled, 'Absence');

    expect(tfRows(TraineeFollowUp::forEnrolment($lea, $user, $trainer))[$cancelled->id]['can_record'])->toBeFalse();

    (new AttendanceClosure)->forceFill(['training_session_id' => $session->id, 'month' => '2026-09-01', 'closed_at' => now()])->save();
    $follow = TraineeFollowUp::forEnrolment($lea->refresh(), $user, $trainer);
    $agenda = collect(IndividualAgenda::of($lea, PlanningPeriod::of('month', CarbonImmutable::parse('2026-09-15')), $user, $trainer)['seances'])->keyBy('id');

    expect(tfRows($follow)[$own->id]['can_record'])->toBeFalse()
        ->and($agenda[$own->id]['can_attendance'])->toBeFalse();
});

it('is read only without the attendance right', function () {
    ['user' => $user, 'trainer' => $trainer, 'own' => $own, 'lea' => $lea] = tfSetUp();
    $reader = l2User([Permissions::SEANCES_VIEW => AccessScope::Trainer]);
    $mine = Trainers::forUser($reader) ?? Trainers::ensureForUser($reader);
    $own->forceFill(['trainer_id' => $mine->id])->save();

    $follow = TraineeFollowUp::forEnrolment($lea, $reader, $mine);
    $agenda = IndividualAgenda::of($lea, PlanningPeriod::of('month', CarbonImmutable::parse('2026-09-15')), $reader, $mine);

    expect(collect($follow['seances'])->pluck('can_record')->unique()->all())->toBe([false])
        ->and(collect($agenda['seances'])->pluck('can_attendance')->unique()->all())->toBe([false]);
});

it('never sends e-mail, planning id or reasons', function () {
    ['user' => $user, 'trainer' => $trainer, 'future' => $future, 'lea' => $lea] = tfSetUp();
    app(Writer::class)->exemptSeances($lea, [$future->id], 'Raison privée');
    $period = PlanningPeriod::of('month', CarbonImmutable::parse('2026-09-15'));

    $follow = TraineeFollowUp::forEnrolment($lea->refresh(), $user, $trainer);
    $agenda = collect(IndividualAgenda::of($lea, $period, $user, $trainer)['seances'])->keyBy('id');
    $manager = IndividualAgenda::of($lea, $period, tfEditor());

    expect($follow)->not->toHaveKeys(['email', 'planning_enrolment_id'])
        ->and($agenda[$future->id]['individual']['kind'])->toBe('exempted')
        ->and($agenda[$future->id]['individual']['reason'])->toBeNull()
        ->and(IndividualAgenda::of($lea, $period, $user, $trainer)['can_edit'])->toBeFalse()
        ->and(collect($manager['seances'])->firstWhere('id', $future->id)['individual']['reason'])->toBe('Raison privée');
});

it('keeps the manager follow-up unchanged', function () {
    ['lea' => $lea, 'own' => $own, 'session' => $session] = tfSetUp();
    $manager = tfEditor();

    $without = TraineeFollowUp::forEnrolment($lea, $manager);
    $withNull = TraineeFollowUp::forEnrolment($lea, $manager, null);

    expect($without)->toBe($withNull)
        ->and($without['session']['href'])->toBe("/sessions/{$session->id}")
        ->and($without)->toHaveKey('planning_enrolment_id')
        ->and(tfRows($without)[$own->id]['can_record'])->toBeTrue();
});
