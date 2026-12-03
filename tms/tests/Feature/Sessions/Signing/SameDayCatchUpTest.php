<?php

use App\Modules\Core\Tenancy\TenantStorage;
use App\Modules\Sessions\Attendance\Signing\AttendanceSignature;
use App\Modules\Sessions\Public\AttendanceSigning;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

require_once __DIR__.'/../Support/lot2a.php';
require_once __DIR__.'/../Support/planning.php';
require_once __DIR__.'/../Support/attendance.php';
require_once __DIR__.'/../Support/signing.php';

beforeEach(function () {
    plSetUp();
    Storage::fake(TenantStorage::DISK);
    Mail::fake();
    sgNow();
});

afterEach(fn () => CarbonImmutable::setTestNow());

/**
 * Today's morning validated with Paul signed and Léa not: the case of a
 * trainee who missed the signing the same day.
 *
 * @return array{slot: string, lea: string, seance: string, session: string}
 */
function sdValidatedToday(bool $validate = true): array
{
    $session = plSession();
    $seance = plSeance(plModule($session), '2026-09-10', '09:00', '12:00');
    $lea = atEnrol($session, 'Durand');
    $paul = atEnrol($session, 'Petit');
    $slotId = sgOpen($session)['slot']->id;
    app(AttendanceSigning::class)->recordExternal($slotId, $paul->id, CarbonImmutable::now(), null, 'fake');
    if ($validate) {
        app(AttendanceSigning::class)->validateExternal($slotId, 'fake', null, 'Marie Martin');
    }

    return ['slot' => $slotId, 'lea' => $lea->id, 'seance' => $seance->id, 'session' => $session->id];
}

it('offers a catch-up the same day once the half-day is validated', function () {
    $x = sdValidatedToday();
    $this->actingAs(atManager());

    $this->getJson("/sessions/emargement/{$x['slot']}/state")->assertOk()->assertJsonPath('can_catch_up', true);
    $this->getJson("/seances/{$x['seance']}/attendance")->assertOk()->assertJsonPath('slots.0.can_catch_up', true);

    $url = $this->postJson("/sessions/emargement/{$x['slot']}/catch-up")->assertOk()->json('catch_up.public_url');
    $token = substr((string) $url, strrpos((string) $url, '/') + 1);
    auth()->logout();
    $this->postJson("/emargement/r/{$token}", ['enrolment_id' => $x['lea'], 'drawing' => sigDrawing()])->assertCreated();

    expect(AttendanceSignature::query()->where('enrolment_id', $x['lea'])->sole())
        ->kind->toBe(AttendanceSignature::KIND_ONSITE)->confirmed_at->toBeNull();
});

it('sends a catch-up link the same day once the half-day is validated', function () {
    $x = sdValidatedToday();

    $this->actingAs(atManager())->postJson("/sessions/emargement/{$x['slot']}/catch-up-links", ['enrolment_id' => $x['lea'], 'email' => 'lea@example.test'])
        ->assertOk();
});

it('lists today\'s validated half-day among the half-days to catch up', function () {
    $x = sdValidatedToday();

    $this->actingAs(atManager())->getJson("/sessions/{$x['session']}/rattrapages/demi-journees?enrolment={$x['lea']}")
        ->assertOk()
        ->assertJsonPath('halves', [['date' => '2026-09-10', 'half' => 'morning', 'label' => 'jeudi 10 septembre 2026 - matin']]);
});

it('keeps the online signing, not a catch-up, while today\'s half-day is not validated', function () {
    $x = sdValidatedToday(validate: false);
    $this->actingAs(atManager());

    $this->getJson("/sessions/emargement/{$x['slot']}/state")->assertOk()->assertJsonPath('can_catch_up', false);
    $this->getJson("/seances/{$x['seance']}/attendance")->assertOk()->assertJsonPath('slots.0.can_catch_up', false);
    $this->postJson("/sessions/emargement/{$x['slot']}/catch-up")->assertStatus(409)
        ->assertJsonPath('message', 'Le jour même, utilisez l\'émargement en ligne.');
    $this->postJson("/sessions/emargement/{$x['slot']}/catch-up-links", ['enrolment_id' => $x['lea'], 'email' => 'lea@example.test'])
        ->assertStatus(409)->assertJsonPath('message', 'Le jour même, utilisez l\'émargement en ligne.');
    $this->getJson("/sessions/{$x['session']}/rattrapages/demi-journees?enrolment={$x['lea']}")
        ->assertOk()->assertJsonPath('halves', []);
});

it('offers a past half-day validated without his signature in the group catch-up', function () {
    $x = sdValidatedToday();
    sgNow('2026-09-11 10:00');

    $this->actingAs(atManager())->getJson("/sessions/{$x['session']}/rattrapages/demi-journees?enrolment={$x['lea']}")
        ->assertOk()
        ->assertJsonPath('halves', [['date' => '2026-09-10', 'half' => 'morning', 'label' => 'jeudi 10 septembre 2026 - matin']]);
});
