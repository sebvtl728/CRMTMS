<?php

use App\Modules\Admissions\Permissions;
use App\Modules\Connectors\Core\ConnectorRun;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\UploadedFile;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/../Support/admissions.php';
require_once __DIR__.'/../Support/info-meetings.php';
require_once __DIR__.'/../../Catalogue/Support/assistant.php';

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
        ->assertJson(['message' => 'Lecture impossible : reprenez la photo, document à plat, net et sans reflet.'])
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

it('keeps the scan to its user and meeting, and needs the right to scan', function () {
    $meeting = imMeeting();
    $admin = admin(twoFactor: true);
    [$token] = isStart($this, $meeting, $admin);

    $this->actingAs(admin(twoFactor: true))->getJson("/admissions/infos-collectives/{$meeting->id}/id-scan/{$token}")->assertNotFound();
    $this->actingAs($admin)->getJson('/admissions/infos-collectives/'.imMeeting()->id."/id-scan/{$token}")->assertNotFound();

    $viewer = userWithPermissions([Permissions::INFO_MEETINGS_VIEW, Permissions::INFO_MEETINGS_MANAGE]);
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

const ID_SCAN_LETTER = "ATTESTATION D'INSCRIPTION\nMadame Jeanne MARTIN, née le 03/05/1990\n12 rue des Lilas\n67000 Strasbourg\njeanne.martin@example.fr - 06 12 34 56 78\nIdentifiant France Travail : 1234567A\n";

/** The AI answers $fields (every key of the schema, null when not given). */
function isAi(array $fields): void
{
    fakeAssistantAi(json_encode([...array_fill_keys(['civility', 'first_name', 'last_name', 'birth_date', 'mobile', 'email', 'address_line1', 'address_line2', 'postal_code', 'city', 'france_travail_id'], null), ...$fields]));
}

/** Posts a photo for a fresh scan of $meeting; returns the response. */
function isPost(mixed $test, ?string $token = null): mixed
{
    if ($token === null) {
        [$token] = isStart($test, imMeeting(), admin(twoFactor: true));
        Auth::logout();
    }

    return $test->post("/piece-identite/{$token}", ['photo' => isPhoto()], ['Accept' => 'application/json']);
}

it('fills the identity and contact details of any document from its text, read by the AI; the photo never leaves the server', function () {
    assistantConnector();
    isOcr(ID_SCAN_LETTER);
    isAi(['civility' => 'Mme', 'first_name' => 'Jeanne', 'last_name' => 'MARTIN', 'birth_date' => '1990-05-03', 'mobile' => '06 12 34 56 78',
        'email' => 'Jeanne.Martin@example.fr', 'address_line1' => '12 rue des Lilas', 'postal_code' => '67000', 'city' => 'Strasbourg', 'france_travail_id' => '1234567a']);

    $fields = isPost($this)->assertOk()->json('fields');

    expect($fields)->toMatchArray(['civility' => 'Mme', 'first_name' => 'Jeanne', 'last_name' => 'Martin', 'birth_date' => '1990-05-03',
        'email' => 'jeanne.martin@example.fr', 'address_line1' => '12 rue des Lilas', 'postal_code' => '67000', 'city' => 'Strasbourg', 'france_travail_id' => '1234567A'])
        ->and($fields['mobile'])->toContain('12')
        ->and($fields)->not->toHaveKey('address_line2');
    // The page is read in French by Tesseract; only its text goes to the AI.
    Process::assertRan(fn (PendingProcess $p) => is_array($p->command) && $p->command[0] === 'tesseract' && in_array('fra', $p->command, true));
    // And by RapidOCR (cards on a security background), the photo on its input; the AI gets both readings.
    Process::assertRan(fn (PendingProcess $p) => is_array($p->command) && $p->command[0] === '/opt/ocr/bin/python'
        && in_array(resource_path('ocr/read_text.py'), $p->command, true) && is_string($p->input) && $p->input !== '');
    expect(sentToAssistant())->toContain('12 rue des Lilas')->toContain('Lecture 1')->toContain('Lecture 2');
    $body = json_encode(Http::recorded()->first()[0]->data());
    expect($body)->not->toContain('base64')->not->toContain('"image"');
    // Journaled without the identity.
    $run = ConnectorRun::query()->latest('started_at')->first();
    expect($run->status)->toBe('success')->and($run->summary)->toContain('admissions.id_scan')->not->toContain('Martin');
});

it('trusts the identity zone over the AI for the name and birth date, and takes the rest from the AI', function () {
    assistantConnector();
    isOcr(ID_SCAN_PASSPORT."12 RUE DES LILAS 67000 STRASBOURG\n");
    isAi(['first_name' => 'Anna', 'last_name' => 'Erikson', 'birth_date' => '1974-08-21', 'address_line1' => '12 rue des Lilas', 'postal_code' => '67000', 'city' => 'Strasbourg']);

    expect(isPost($this)->assertOk()->json('fields'))->toMatchArray(['civility' => 'Mme', 'first_name' => 'Anna Maria', 'last_name' => 'Eriksson',
        'birth_date' => '1974-08-12', 'address_line1' => '12 rue des Lilas', 'postal_code' => '67000', 'city' => 'Strasbourg']);
});

it('drops what the AI gives in a wrong shape', function () {
    assistantConnector();
    isOcr(ID_SCAN_LETTER);
    isAi(['civility' => 'Docteur', 'first_name' => 'Jeanne', 'last_name' => 'Martin', 'birth_date' => '2090-01-01', 'email' => 'pas une adresse',
        'postal_code' => 'trop long pour un code', 'mobile' => '12', 'france_travail_id' => '<script>']);

    expect(isPost($this)->assertOk()->json('fields'))->toBe(['first_name' => 'Jeanne', 'last_name' => 'Martin']);
});

it('writes given names as typed: « JEANNE, MARIE » of a driving licence becomes « Jeanne Marie »', function () {
    assistantConnector();
    isOcr("PERMIS DE CONDUIRE\n1. MARTIN\n2. JEANNE, MARIE\n3. 03.05.1990 COLMAR\n");
    isAi(['first_name' => 'JEANNE, MARIE', 'last_name' => 'MARTIN', 'birth_date' => '1990-05-03']);

    expect(isPost($this)->assertOk()->json('fields'))->toBe(['first_name' => 'Jeanne Marie', 'last_name' => 'Martin', 'birth_date' => '1990-05-03']);
});

it('keeps whatever the AI found, even without a name', function () {
    assistantConnector();
    isOcr(ID_SCAN_LETTER);
    isAi(['postal_code' => '67000', 'city' => 'Strasbourg']);

    expect(isPost($this)->assertOk()->json('fields'))->toBe(['postal_code' => '67000', 'city' => 'Strasbourg']);
});

it('describes a failed reading for the support without the identity: lines and characters read, what the AI found', function () {
    assistantConnector();
    isOcr(ID_SCAN_LETTER);
    isAi([]);

    $detail = isPost($this)->assertUnprocessable()->json('errors.detail.0');
    expect($detail)->toContain('texte : 12 lignes')->toContain('IA : rien trouvé')->not->toContain('MARTIN')->not->toContain('Lilas');
});

it('keeps the identity zone when the AI fails, and says so when nothing else was read', function () {
    assistantConnector();
    Http::swap((new Factory)->preventStrayRequests());
    Http::fake(['https://api.anthropic.com/*' => Http::response(['error' => ['type' => 'overloaded_error']], 529)]);
    isOcr(ID_SCAN_PASSPORT);
    expect(isPost($this)->assertOk()->json('fields'))->toMatchArray(['last_name' => 'Eriksson', 'birth_date' => '1974-08-12']);

    isOcr(ID_SCAN_LETTER);
    $answer = isPost($this)->assertUnprocessable();
    expect($answer->json('message'))->toBeString()->not->toBe('');
});

it('reads only the identity zone without an AI connector', function () {
    isOcr(ID_SCAN_LETTER);
    isPost($this)->assertUnprocessable()->assertJson(['message' => 'Lecture impossible : reprenez la photo, document à plat, net et sans reflet.']);
    isOcr(ID_SCAN_PASSPORT);
    expect(isPost($this)->assertOk()->json('fields'))->toBe(['civility' => 'Mme', 'first_name' => 'Anna Maria', 'last_name' => 'Eriksson', 'birth_date' => '1974-08-12']);
});

it('gives a link at most 8 photos', function () {
    [$token] = isStart($this, imMeeting(), admin(twoFactor: true));
    Auth::logout();
    isOcr('RIEN');
    foreach (range(1, 8) as $i) {
        isPost($this, $token)->assertUnprocessable();
    }
    isPost($this, $token)->assertStatus(429)->assertJson(['message' => 'Trop de photos pour ce QR code : affichez-en un nouveau sur l’ordinateur.']);
});

it('never puts « localhost » in the QR code: a phone could not reach it, the public address of the server is used', function () {
    config(['app.url' => 'http://crm-test.local:8080']);
    $meeting = imMeeting();
    $admin = admin(twoFactor: true);

    $url = $this->actingAs($admin)->postJson("http://localhost/admissions/infos-collectives/{$meeting->id}/id-scan")->assertOk()->json('url');
    expect($url)->toStartWith('http://crm-test.local:8080/piece-identite/');

    $url = $this->actingAs($admin)->postJson("http://127.0.0.1/admissions/infos-collectives/{$meeting->id}/id-scan")->assertOk()->json('url');
    expect($url)->toStartWith('http://crm-test.local:8080/piece-identite/');
});
