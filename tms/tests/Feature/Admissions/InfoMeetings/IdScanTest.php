<?php

use App\Modules\Admissions\Permissions;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/../Support/admissions.php';
require_once __DIR__.'/../Support/info-meetings.php';

beforeEach(function () {
    adSetUp();
    $this->travelTo(CarbonImmutable::parse('2026-12-15 13:30', 'Europe/Paris'));
});

const ID_SCAN_PASSPORT = [
    'P<UTOERIKSSON<<ANNA<MARIA<<<<<<<<<<<<<<<<<<<',
    'L898902C36UTO7408122F1204159ZE184226B<<<<<10',
];

/** Starts a scan as $user from the meeting; returns [token, url]. */
function isStart(mixed $test, mixed $meeting, mixed $user): array
{
    $json = $test->actingAs($user)->postJson("/admissions/infos-collectives/{$meeting->id}/id-scan")->assertOk()->json();

    return [$json['token'], $json['url'], $json['svg']];
}

it('starts a scan with a one-time link and its QR code, then hands the read identity to the screen once', function () {
    $meeting = imMeeting();
    $admin = admin(twoFactor: true);
    [$token, $url, $svg] = isStart($this, $meeting, $admin);

    expect($token)->toMatch('/^[A-Za-z0-9]{40}$/')
        ->and($url)->toEndWith("/piece-identite/{$token}")
        ->and($svg)->toStartWith('<svg');
    $this->getJson("/admissions/infos-collectives/{$meeting->id}/id-scan/{$token}")->assertOk()->assertExactJson(['status' => 'waiting']);

    // The phone, without an account.
    Auth::logout();
    $this->get("/piece-identite/{$token}")->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('public/id-scan')->where('state', 'open'))
        ->assertHeader('Content-Security-Policy');
    $this->postJson("/piece-identite/{$token}", ['lines' => ['BRUIT', ...ID_SCAN_PASSPORT]])->assertOk()
        ->assertExactJson(['fields' => ['civility' => 'Mme', 'first_name' => 'Anna Maria', 'last_name' => 'Eriksson', 'birth_date' => '1974-08-12']]);

    $this->actingAs($admin)->getJson("/admissions/infos-collectives/{$meeting->id}/id-scan/{$token}")->assertOk()
        ->assertExactJson(['status' => 'read', 'fields' => ['civility' => 'Mme', 'first_name' => 'Anna Maria', 'last_name' => 'Eriksson', 'birth_date' => '1974-08-12']]);
    // Read once: the identity is forgotten, the link is dead.
    $this->getJson("/admissions/infos-collectives/{$meeting->id}/id-scan/{$token}")->assertNotFound();
    Auth::logout();
    $this->get("/piece-identite/{$token}")->assertNotFound();
});

it('lets the phone page run WebAssembly, and no other page', function () {
    [$token] = isStart($this, imMeeting(), admin(twoFactor: true));
    $other = implode(' ', $this->get('/admissions/infos-collectives')->headers->all('Content-Security-Policy'));
    Auth::logout();
    $phone = implode(' ', $this->get("/piece-identite/{$token}")->headers->all('Content-Security-Policy'));

    expect($phone)->toContain("'wasm-unsafe-eval'")
        ->and($other)->not->toContain('wasm')
        ->and($this->get("/piece-identite/{$token}")->headers->has('X-Csp-Wasm'))->toBeFalse();
});

it('answers an unreadable photo in French and keeps the link open for another try', function () {
    $meeting = imMeeting();
    $admin = admin(twoFactor: true);
    [$token] = isStart($this, $meeting, $admin);
    Auth::logout();

    $this->postJson("/piece-identite/{$token}", ['lines' => ['BONJOUR']])->assertUnprocessable()
        ->assertJson(['message' => 'Lecture impossible : reprenez la photo, bande du bas bien nette et sans reflet.']);
    $this->postJson("/piece-identite/{$token}", ['lines' => array_fill(0, 30, 'X')])->assertUnprocessable();
    $this->postJson("/piece-identite/{$token}", ['lines' => ID_SCAN_PASSPORT])->assertOk();
});

it('kills the link after 10 minutes, and answers the same 404 to any unknown link', function () {
    $meeting = imMeeting();
    $admin = admin(twoFactor: true);
    [$token] = isStart($this, $meeting, $admin);
    $this->travel(11)->minutes();
    Auth::logout();

    $this->get("/piece-identite/{$token}")->assertNotFound()->assertInertia(fn (Assert $page) => $page->component('public/id-scan')->where('state', 'invalid'));
    $this->postJson("/piece-identite/{$token}", ['lines' => ID_SCAN_PASSPORT])->assertNotFound();
    $this->get('/piece-identite/'.str_repeat('a', 40))->assertNotFound();
});

it('keeps the scan to its user and meeting, and needs the right to update candidatures', function () {
    $meeting = imMeeting();
    $admin = admin(twoFactor: true);
    [$token] = isStart($this, $meeting, $admin);

    $this->actingAs(admin(twoFactor: true))->getJson("/admissions/infos-collectives/{$meeting->id}/id-scan/{$token}")->assertNotFound();
    $this->actingAs($admin)->getJson('/admissions/infos-collectives/'.imMeeting()->id."/id-scan/{$token}")->assertNotFound();

    $viewer = userWithPermissions([Permissions::CANDIDATURES_VIEW]);
    $this->actingAs($viewer)->postJson("/admissions/infos-collectives/{$meeting->id}/id-scan")->assertForbidden();
});

it('forgets the scan when the screen cancels it: a late phone finds a dead link', function () {
    $meeting = imMeeting();
    $admin = admin(twoFactor: true);
    [$token] = isStart($this, $meeting, $admin);

    $this->actingAs(admin(twoFactor: true))->deleteJson("/admissions/infos-collectives/{$meeting->id}/id-scan/{$token}")->assertNotFound();
    $this->actingAs($admin)->deleteJson("/admissions/infos-collectives/{$meeting->id}/id-scan/{$token}")->assertNoContent();
    Auth::logout();
    $this->postJson("/piece-identite/{$token}", ['lines' => ID_SCAN_PASSPORT])->assertNotFound();
});

it('stores nothing in the database nor the audit log', function () {
    $meeting = imMeeting();
    [$token] = isStart($this, $meeting, admin(twoFactor: true));
    Auth::logout();
    $before = DB::table('audit_logs')->count();
    $this->postJson("/piece-identite/{$token}", ['lines' => ID_SCAN_PASSPORT])->assertOk();

    expect(DB::table('audit_logs')->count())->toBe($before)
        ->and(json_encode(DB::table('audit_logs')->get()))->not->toContain('ERIKSSON')->not->toContain('Eriksson');
});
