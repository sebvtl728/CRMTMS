<?php

use App\Modules\Admissions\Permissions;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/../Support/admissions.php';
require_once __DIR__.'/../Support/info-meetings.php';

beforeEach(function () {
    adSetUp();
    $this->travelTo(CarbonImmutable::parse('2026-12-15 13:30', 'Europe/Paris'));
});

const ID_SCAN_PASSPORT = "REPUBLIQUE\nP<UTOERIKSSON<<ANNA<MARIA<<<<<<<<<<<<<<<<<<<\nL898902C36UTO7408122F1204159ZE184226B<<<<<10\n";

/** Tesseract reads $text on every try. */
function isOcr(string $text): void
{
    Process::fake(['*' => Process::result(output: $text)]);
}

function isPhoto(): UploadedFile
{
    return UploadedFile::fake()->image('piece.jpg', 800, 600);
}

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
    isOcr(ID_SCAN_PASSPORT);
    $this->post("/piece-identite/{$token}", ['photo' => isPhoto()], ['Accept' => 'application/json'])->assertOk()
        ->assertExactJson(['fields' => ['civility' => 'Mme', 'first_name' => 'Anna Maria', 'last_name' => 'Eriksson', 'birth_date' => '1974-08-12']]);
    // Read on the server by Tesseract with the OCR-B model, the photo on its input (never written).
    Process::assertRan(fn (PendingProcess $p) => is_array($p->command) && $p->command[0] === 'tesseract'
        && in_array('ocrb', $p->command, true) && in_array('stdin', $p->command, true) && is_string($p->input) && $p->input !== '');

    $this->actingAs($admin)->getJson("/admissions/infos-collectives/{$meeting->id}/id-scan/{$token}")->assertOk()
        ->assertExactJson(['status' => 'read', 'fields' => ['civility' => 'Mme', 'first_name' => 'Anna Maria', 'last_name' => 'Eriksson', 'birth_date' => '1974-08-12']]);
    // Read once: the identity is forgotten, the link is dead.
    $this->getJson("/admissions/infos-collectives/{$meeting->id}/id-scan/{$token}")->assertNotFound();
    Auth::logout();
    $this->get("/piece-identite/{$token}")->assertNotFound();
});

it('answers an unreadable photo in French and keeps the link open for another try', function () {
    $meeting = imMeeting();
    $admin = admin(twoFactor: true);
    [$token] = isStart($this, $meeting, $admin);
    Auth::logout();

    // What was read is described for the support, the identity masked.
    isOcr("IDFRADOUEL<<<<<<<<<<<<<<<<<<<<932013\nBONJOUR\n");
    $this->post("/piece-identite/{$token}", ['photo' => isPhoto()], ['Accept' => 'application/json'])->assertUnprocessable()
        ->assertJson(['message' => 'Lecture impossible : reprenez la photo, bande du bas bien nette et sans reflet.'])
        ->assertJsonPath('errors.detail.0', 'IDFRAAAAAA<<<<<<<<<<<<<<<<<<<<999999 (36)');
    // Not a photo.
    $this->post("/piece-identite/{$token}", ['photo' => UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')], ['Accept' => 'application/json'])
        ->assertUnprocessable()->assertJson(['message' => 'La photo n’a pas pu être lue : reprenez-la.']);
    $this->postJson("/piece-identite/{$token}", [])->assertUnprocessable();
    isOcr(ID_SCAN_PASSPORT);
    $this->post("/piece-identite/{$token}", ['photo' => isPhoto()], ['Accept' => 'application/json'])->assertOk();
});

it('kills the link after 10 minutes, and answers the same 404 to any unknown link', function () {
    $meeting = imMeeting();
    $admin = admin(twoFactor: true);
    [$token] = isStart($this, $meeting, $admin);
    $this->travel(11)->minutes();
    Auth::logout();

    $this->get("/piece-identite/{$token}")->assertNotFound()->assertInertia(fn (Assert $page) => $page->component('public/id-scan')->where('state', 'invalid'));
    $this->post("/piece-identite/{$token}", ['photo' => isPhoto()], ['Accept' => 'application/json'])->assertNotFound();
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
    isOcr(ID_SCAN_PASSPORT);
    $this->post("/piece-identite/{$token}", ['photo' => isPhoto()], ['Accept' => 'application/json'])->assertNotFound();
});

it('stores nothing in the database nor the audit log', function () {
    $meeting = imMeeting();
    [$token] = isStart($this, $meeting, admin(twoFactor: true));
    Auth::logout();
    $before = DB::table('audit_logs')->count();
    isOcr(ID_SCAN_PASSPORT);
    $this->post("/piece-identite/{$token}", ['photo' => isPhoto()], ['Accept' => 'application/json'])->assertOk();

    expect(DB::table('audit_logs')->count())->toBe($before)
        ->and(json_encode(DB::table('audit_logs')->get()))->not->toContain('ERIKSSON')->not->toContain('Eriksson');
});
