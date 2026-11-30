<?php

use App\Modules\Sessions\Attendance\Attendances;
use App\Modules\Sessions\Attendance\Signing\AttendanceSignature;
use App\Modules\Sessions\Attendance\Signing\SignSlot;
use App\Modules\Sessions\Permissions;
use App\Modules\Sessions\Planning\IndividualAgenda;
use App\Modules\Sessions\Planning\IndividualPlanningWriter as Writer;
use App\Modules\Sessions\Planning\PlanningPeriod;
use App\Modules\Sessions\Planning\WorkingDays;
use App\Modules\Sessions\Public\Paperwork;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/Support/lot2a.php';
require_once __DIR__.'/Support/planning.php';
require_once __DIR__.'/Support/attendance.php';

beforeEach(function () {
    plSetUp();
    $this->travelTo(CarbonImmutable::parse('2026-09-01 08:00', 'Europe/Paris'));
});

function iaMonth(string $date = '2026-09-01'): PlanningPeriod
{
    return PlanningPeriod::of('month', WorkingDays::day($date));
}

function iaManager()
{
    return userWithPermissions([Permissions::SESSIONS_VIEW, Permissions::SESSIONS_UPDATE, Permissions::SEANCES_VIEW,
        Permissions::ATTENDANCE_MANAGE, Permissions::ATTENDANCE_CLOSE]);
}

function iaReader()
{
    return userWithPermissions([Permissions::SESSIONS_VIEW]);
}

function iaApprentice(string $from = '2026-09-01', string $to = '2026-09-30'): void
{
    Paperwork::registerAlternance(fn (string $dossierId) => [
        'contract_type' => 'apprenticeship', 'starts_on' => $from, 'ends_on' => $to,
        'apprentice_person_id' => 'x', 'employer_organisation_id' => 'y', 'tutor_person_id' => null,
        'opco_organisation_id' => null, 'rncp_code' => null, 'training_id' => null,
    ]);
}

/** @param list<array<string, mixed>> $seances */
function iaRow(array $seances, string $id): array
{
    return collect($seances)->firstWhere('id', $id) ?? throw new RuntimeException("Séance {$id} absente");
}

it('lists only the séances of the period with their individual state', function () {
    $session = plSession('2026-09-01', '2026-10-31');
    $module = plModule($session);
    $first = plSeance($module, '2026-09-02', '09:00', '17:00', ['break_minutes' => 60]);
    $second = plSeance($module, '2026-09-03', '09:00', '12:30');
    plSeance($module, '2026-10-15', '09:00', '12:30');
    $lea = atEnrol($session);
    $this->actingAs($manager = iaManager());
    app(Writer::class)->setOwnHours($lea, $first->id, '14:00', '17:00', 0);
    app(Writer::class)->exemptSeances($lea, [$second->id], 'VAE');

    $agenda = IndividualAgenda::of($lea->refresh(), iaMonth(), $manager);

    expect($agenda['seances'])->toHaveCount(2)
        ->and(iaRow($agenda['seances'], $second->id)['individual'])->toMatchArray(['kind' => 'exempted', 'reason' => 'VAE'])
        ->and(iaRow($agenda['seances'], $first->id)['individual'])->toMatchArray(['kind' => 'normal', 'own_hours' => true, 'start' => '14:00', 'end' => '17:00'])
        ->and($agenda['can_edit'])->toBeTrue()
        ->and($agenda['period']['view'])->toBe('month');
});

it('hides the reason and every action from a reader who cannot update', function () {
    $session = plSession();
    $seance = plSeance(plModule($session), '2026-09-03');
    $lea = atEnrol($session);
    $this->actingAs(atManager());
    app(Writer::class)->exemptSeances($lea, [$seance->id], 'Raison personnelle');

    $agenda = IndividualAgenda::of($lea->refresh(), iaMonth(), iaReader());

    expect($agenda['can_edit'])->toBeFalse()
        ->and(iaRow($agenda['seances'], $seance->id)['individual'])->toMatchArray(['kind' => 'exempted', 'reason' => null]);
});

it('shows attendance only to who may read it', function () {
    $this->travelTo(CarbonImmutable::parse('2026-09-10 08:00', 'Europe/Paris'));
    $session = plSession();
    $seance = plSeance(plModule($session), '2026-09-03');
    $lea = atEnrol($session);
    $this->actingAs($manager = atManager());
    app(Attendances::class)->record($seance, $lea->id, 'present', null, null);

    $managed = IndividualAgenda::of($lea, iaMonth(), $manager);
    $read = IndividualAgenda::of($lea, iaMonth(), iaReader());

    expect(iaRow($managed['seances'], $seance->id)['individual']['attendance'])->toBe('present')
        ->and($managed['can_attendance'])->toBeTrue()
        ->and(iaRow($read['seances'], $seance->id)['individual']['attendance'])->toBeNull()
        ->and($read['can_attendance'])->toBeFalse();
});

it('marks company days for an apprentice only, within his contract and stay', function () {
    $session = plSession();
    $module = plModule($session);
    plSeance($module, '2026-09-02');
    plSeance($module, '2026-09-03');
    $lea = atEnrol($session);
    $lea->forceFill(['left_on' => '2026-09-20'])->save();
    $this->actingAs($manager = atManager());

    expect(IndividualAgenda::of($lea, iaMonth(), $manager)['company_days'])->toBe([]);

    iaApprentice();
    $days = IndividualAgenda::of($lea, iaMonth(), $manager)['company_days'];

    expect($days)->toContain('2026-09-04')->toContain('2026-09-18')
        ->not->toContain('2026-09-02')->not->toContain('2026-09-05')->not->toContain('2026-09-25');
});

it('never counts a day with only exempted séances as a company day', function () {
    $session = plSession();
    $seance = plSeance(plModule($session), '2026-09-03');
    $lea = atEnrol($session);
    $this->actingAs($manager = atManager());
    app(Writer::class)->exemptSeances($lea, [$seance->id], null);
    iaApprentice();

    $days = IndividualAgenda::of($lea->refresh(), iaMonth(), $manager)['company_days'];

    expect($days)->not->toContain('2026-09-03')->toContain('2026-09-04');
});

it('renders the follow-up page with the agenda', function () {
    $session = plSession();
    plSeance(plModule($session), '2026-09-03');
    $lea = atEnrol($session);

    $this->actingAs(atManager())->get("/sessions/{$session->id}/stagiaires/{$lea->id}/suivi?view=month&date=2026-09-01")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('sessions/sessions/enrolment-follow-up')
            ->where('agenda.period.view', 'month')
            ->where('agenda.period.month', '2026-09')
            ->has('agenda.seances', 1)
            ->has('follow_up'));
});

it('reads a period with a bounded number of queries', function () {
    $session = plSession();
    $module = plModule($session);
    $lea = atEnrol($session);
    $this->actingAs($manager = atManager());
    iaApprentice();
    $count = function () use ($lea, $manager): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        IndividualAgenda::of($lea->refresh(), iaMonth(), $manager);
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };
    foreach (['2026-09-01', '2026-09-02', '2026-09-03', '2026-09-04', '2026-09-07'] as $day) {
        plSeance($module, $day);
    }
    $count(); // Permissions loaded once.
    $few = $count();
    foreach (range(8, 30) as $d) {
        $day = sprintf('2026-09-%02d', $d);
        if (! in_array(CarbonImmutable::parse($day)->dayOfWeekIso, [6, 7], true)) {
            plSeance($module, $day);
        }
    }

    expect($count())->toBe($few)->and($few)->toBeLessThan(40);
});

it('locks a séance he signed online before any attendance is written', function () {
    $session = plSession();
    $seance = plSeance(plModule($session), '2026-09-03', '09:00', '12:30');
    $lea = atEnrol($session);
    $this->actingAs($manager = iaManager());
    $slot = SignSlot::query()->create(['training_session_id' => $session->id, 'date' => '2026-09-03', 'half' => SignSlot::MORNING,
        'status' => SignSlot::CLOSED, 'opened_at' => now()]);
    AttendanceSignature::query()->create(['slot_id' => $slot->id, 'enrolment_id' => $lea->id, 'drawing_path' => null,
        'signed_at' => now(), 'kind' => AttendanceSignature::KIND_REMOTE]);

    $agenda = IndividualAgenda::of($lea, iaMonth(), $manager);

    expect(iaRow($agenda['seances'], $seance->id)['individual']['locked'])->toBe('attendance');
});
