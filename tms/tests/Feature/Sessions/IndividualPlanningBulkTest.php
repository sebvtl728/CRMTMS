<?php

use App\Modules\Sessions\Attendance\Attendances;
use App\Modules\Sessions\Attendance\Closures;
use App\Modules\Sessions\Modules\SessionModule;
use App\Modules\Sessions\Permissions;
use App\Modules\Sessions\Planning\EnrolmentAdjustment;
use App\Modules\Sessions\Planning\IndividualPlanningWriter as Writer;
use Carbon\CarbonImmutable;

require_once __DIR__.'/Support/lot2a.php';
require_once __DIR__.'/Support/planning.php';
require_once __DIR__.'/Support/attendance.php';

beforeEach(function () {
    plSetUp();
    $this->travelTo(CarbonImmutable::parse('2026-09-12 08:00', 'Europe/Paris'));
});

function ibManager()
{
    return userWithPermissions([Permissions::SESSIONS_VIEW, Permissions::SESSIONS_UPDATE, Permissions::SEANCES_VIEW,
        Permissions::ATTENDANCE_MANAGE, Permissions::ATTENDANCE_CLOSE]);
}

/** @return list<string> the séance ids he is exempted from, one by one */
function ibExempted(string $enrolmentId): array
{
    return EnrolmentAdjustment::query()->where('enrolment_id', $enrolmentId)->where('kind', EnrolmentAdjustment::EXEMPT_SEANCE)
        ->pluck('seance_id')->sort()->values()->all();
}

it('exempts a whole week and skips locked séances', function () {
    $session = plSession();
    $module = plModule($session);
    $week = collect(['2026-09-07', '2026-09-08', '2026-09-09', '2026-09-10', '2026-09-11'])->map(fn ($d) => plSeance($module, $d));
    plSeance($module, '2026-09-14');
    $lea = atEnrol($session);
    $this->actingAs(ibManager());
    app(Attendances::class)->record($week[1], $lea->id, 'present', null, null);
    $before = (float) ($lea->refresh()->planned_hours ?? $session->planned_hours);

    $this->post("/enrolments/{$lea->id}/planning/exemptions", ['span' => 'week', 'date' => '2026-09-09', 'reason' => 'VAE'])
        ->assertRedirect()->assertSessionHas('status', '4 séances dispensées, 1 ignorée (présence déjà saisie).');

    expect(ibExempted($lea->id))->toBe($week->except(1)->pluck('id')->sort()->values()->all())
        ->and((float) $lea->refresh()->planned_hours)->toBe($before - 4 * 3.5);
});

it('skips the séances of a closed month in a week across two months', function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-01 08:00', 'Europe/Paris'));
    $session = plSession('2026-09-01', '2026-10-31');
    $module = plModule($session);
    $september = [plSeance($module, '2026-09-29'), plSeance($module, '2026-09-30')];
    $october = [plSeance($module, '2026-10-01'), plSeance($module, '2026-10-02')];
    $lea = atEnrol($session);
    $this->actingAs(ibManager());
    app(Closures::class)->close($session, '2026-09');

    $this->post("/enrolments/{$lea->id}/planning/exemptions", ['span' => 'week', 'date' => '2026-10-01'])
        ->assertRedirect()->assertSessionHas('status', '2 séances dispensées, 2 ignorées (mois clôturé).');

    expect(ibExempted($lea->id))->toBe(collect($october)->pluck('id')->sort()->values()->all());
});

it('never exempts an added séance nor a séance of an exempted module', function () {
    $session = plSession();
    $module = plModule($session);
    $other = SessionModule::query()->create(['training_session_id' => $session->id, 'position' => 2, 'title' => 'Pratique', 'planned_minutes' => 420, 'dating_mode' => 'seances']);
    plSeance($module, '2026-09-07');
    plSeance($other, '2026-09-08');
    plSeance($other, '2026-09-09');
    $host = plSession();
    $guest = plSeance(plModule($host), '2026-09-10');
    $lea = atEnrol($session);
    $this->actingAs(ibManager());
    app(Writer::class)->exemptModule($lea, $other->id, null);
    app(Writer::class)->addSeances($lea, [$guest->id], null);

    $this->post("/enrolments/{$lea->id}/planning/exemptions", ['span' => 'week', 'date' => '2026-09-07'])
        ->assertRedirect()->assertSessionHas('status', '1 séance dispensée, 3 ignorées (module déjà dispensé, rattrapage).');

    expect(ibExempted($lea->id))->toHaveCount(1);
});

it('removes the exemptions of a week', function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-01 08:00', 'Europe/Paris'));
    $session = plSession('2026-09-01', '2026-10-31');
    $module = plModule($session);
    $seances = [plSeance($module, '2026-09-30'), plSeance($module, '2026-10-01'), plSeance($module, '2026-10-02')];
    $lea = atEnrol($session);
    $this->actingAs(ibManager());
    app(Writer::class)->exemptSeances($lea, collect($seances)->pluck('id')->all(), null);
    $exempted = $lea->refresh()->planned_hours;
    app(Closures::class)->close($session, '2026-09');

    $this->delete("/enrolments/{$lea->id}/planning/exemptions", ['span' => 'week', 'date' => '2026-10-02'])
        ->assertRedirect()->assertSessionHas('status', '2 dispenses annulées, 1 ignorée (mois clôturé).');

    expect(ibExempted($lea->id))->toBe([$seances[0]->id])
        ->and((float) $lea->refresh()->planned_hours)->toBe((float) $exempted + 7.0);
});

it('says when there is nothing to exempt on that day', function () {
    $session = plSession();
    plSeance(plModule($session), '2026-09-07');
    $lea = atEnrol($session);
    $this->actingAs(ibManager());

    $this->post("/enrolments/{$lea->id}/planning/exemptions", ['span' => 'day', 'date' => '2026-09-08'])
        ->assertRedirect()->assertSessionHas('status', 'Aucune séance à dispenser.');
});

it('keeps all-or-nothing for seance_ids', function () {
    $session = plSession();
    $module = plModule($session);
    $done = plSeance($module, '2026-09-07');
    $free = plSeance($module, '2026-09-08');
    $lea = atEnrol($session);
    $this->actingAs(ibManager());
    app(Attendances::class)->record($done, $lea->id, 'present', null, null);

    $this->post("/enrolments/{$lea->id}/planning/exemptions", ['seance_ids' => [$done->id, $free->id]])->assertStatus(409);

    expect(ibExempted($lea->id))->toBe([]);
});

it('refuses a bulk exemption to who cannot update', function () {
    $session = plSession();
    plSeance(plModule($session), '2026-09-07');
    $lea = atEnrol($session);
    $this->actingAs(userWithPermissions([Permissions::SESSIONS_VIEW]));

    $this->post("/enrolments/{$lea->id}/planning/exemptions", ['span' => 'week', 'date' => '2026-09-07'])->assertForbidden();
    $this->delete("/enrolments/{$lea->id}/planning/exemptions", ['span' => 'week', 'date' => '2026-09-07'])->assertForbidden();
});

it('validates the span and the date', function () {
    $session = plSession();
    $lea = atEnrol($session);
    $this->actingAs(ibManager());

    $this->post("/enrolments/{$lea->id}/planning/exemptions", ['span' => 'month', 'date' => '2026-09-07'])->assertSessionHasErrors('span');
    $this->post("/enrolments/{$lea->id}/planning/exemptions", ['span' => 'week', 'date' => '2026-02-31'])->assertSessionHasErrors('date');
});
