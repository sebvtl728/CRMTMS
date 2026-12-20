<?php

use App\Exceptions\UserFacingHttpException;
use App\Modules\Admissions\Candidatures\Candidature;
use App\Modules\Core\Companies\Company;
use App\Modules\Crm\People\Person;
use App\Modules\Sessions\Attendance\Attendances;
use App\Modules\Sessions\Booklets\CentrePages;
use App\Modules\Sessions\Booklets\CompanyPages;
use App\Modules\Sessions\Booklets\FollowUpGrid;
use App\Modules\Sessions\Booklets\FollowUpLink;
use App\Modules\Sessions\Booklets\FollowUpLinks;
use App\Modules\Sessions\Booklets\FollowUpMail;
use App\Modules\Sessions\Booklets\FollowUpPage;
use App\Modules\Sessions\Booklets\Journal\MonthJournal;
use App\Modules\Sessions\Booklets\Journal\SeanceJournals;
use App\Modules\Sessions\Booklets\SendFollowUpLink;
use App\Modules\Sessions\Enrolments\Enrolment;
use App\Modules\Sessions\Planning\Seance;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/Support/admissions.php';
require_once __DIR__.'/Support/booklet.php';

beforeEach(function () {
    adSetUp();
    Storage::fake('local');
    Company::factory()->default()->create();
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-02-15 10:00', 'Europe/Paris'));
    Mail::fake();
    $this->c = bookletApprentice();
    Person::query()->whereKey($this->c->person_id)->update(['email' => 'lea.durand@example.test']);
});

afterEach(fn () => CarbonImmutable::setTestNow());

/** The company page of January of the apprentice's booklet. */
function pcbPage(Candidature $c): FollowUpPage
{
    return CompanyPages::page((string) $c->dossier_id, $c->person_id, '2027-01');
}

/** Sends the link of $signer for January and returns its plain token (read from the queued job). */
function pcbToken(Candidature $c, string $signer): string
{
    Queue::fake();
    $link = app(FollowUpLinks::class)->send(pcbPage($c), $signer, admin());

    return pcbQueued($link);
}

function pcbQueued(FollowUpLink $link): string
{
    $token = null;
    Queue::assertPushed(SendFollowUpLink::class, function (SendFollowUpLink $job) use ($link, &$token) {
        if ($job->linkId === $link->id) {
            $token = $job->token;
        }

        return true;
    });

    return (string) $token;
}

/** The last code e-mailed (read from the faked mail). */
function pcbCode($test, string $token): string
{
    $test->postJson("/livret/{$token}/code")->assertOk();
    $code = null;
    Mail::assertSent(FollowUpMail::class, function (FollowUpMail $mail) use (&$code) {
        if (preg_match('/\b(\d{6})\b/', $mail->text, $m) === 1) {
            $code = $m[1];
        }

        return true;
    });

    return (string) $code;
}

it('lets the apprentice type and sign his month (company and centre pages), then the tutor observe, mark and sign', function () {
    $c = $this->c;
    $token = pcbToken($c, FollowUpLink::TRAINEE);

    $this->get("/livret/{$token}")->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('public/follow-up-booklet')->where('part', 'company')->where('state', 'open')->where('signer', 'trainee')
        ->where('month_label', 'Janvier 2027')->where('employer', 'Hôtel du Parc')->has('pages', 2)->where('grid', null)
        ->where('pages.1.place', 'centre')->where('save_url', "/livret/{$token}/save"));
    // The request of the apprenticeship booklet, unchanged.
    $this->postJson("/livret/{$token}/save", ['entries' => ['company' => ['w1' => 'Mise en place du buffet'], 'centre' => ['w2' => 'Cours de sauces']]])->assertOk();
    $this->postJson("/livret/{$token}/save", ['entries' => ['company' => ['w2' => 'Service']]])->assertOk();
    $this->postJson("/livret/{$token}/save", ['entries' => ['company' => ['w3' => str_repeat('a', 2001)]]])->assertJsonValidationErrors('entries.company.w3');

    $code = pcbCode($this, $token);
    Mail::assertSent(FollowUpMail::class, fn (FollowUpMail $m) => str_contains($m->text, 'signer le livret d\'apprentissage'));
    Queue::fake();
    $this->postJson("/livret/{$token}/sign", ['code' => $code, 'drawing' => sigDrawing()])->assertCreated();

    $page = pcbPage($c)->fresh();
    $january = collect(CompanyPages::months((string) $c->dossier_id, $c->person_id))->firstWhere('month', '2027-01');
    expect($page->entries)->toMatchArray(['w1' => 'Mise en place du buffet', 'w2' => 'Service'])
        ->and($january['page']['trainee']['status'])->toBe('signed')
        ->and($january['centre']['entries']['w2'])->toBe('Cours de sauces')
        ->and($january['centre']['trainee']['status'])->toBe('signed')
        ->and(CentrePages::learner((string) $c->dossier_id, $c->person_id)['2027-01']['signed'])->toBe(CentrePages::ONLINE)
        ->and(Storage::disk('local')->exists($page->trainee_signature_path))->toBeTrue();
    $this->get("/livret/{$token}")->assertNotFound()->assertInertia(fn (Assert $p) => $p->where('state', 'invalid')->where('part', 'company'));

    // The tutor's link went after the apprentice's signature.
    $tutorLink = FollowUpLink::query()->where('follow_up_page_id', $page->id)->where('signer', FollowUpLink::TUTOR)->sole();
    $tutorToken = pcbQueued($tutorLink);
    $key = app(FollowUpGrid::class)->tree((string) $c->dossier_id, $c->person_id, [FollowUpPage::COMPANY])['types'][0]['competences'][0]['skills'][0]['key'];
    $response = $this->get("/livret/{$tutorToken}")->assertOk()->assertInertia(fn (Assert $p) => $p
        ->where('signer', 'tutor')->where('apprentice', 'Léa D.')->has('pages', 1)->where('pages.0.place', 'company')
        ->where('pages.0.entries.w1', 'Mise en place du buffet')->where('grid.0.competences.0.skills.0.key', $key));
    // Neither the centre page nor anything of the candidature reaches the tutor.
    expect($response->getContent())->not->toContain('Cours de sauces')->not->toContain($c->number);

    $this->postJson("/livret/{$tutorToken}/save", ['observations' => ['w1' => 'Très investie'], 'marks' => [['key' => $key, 'level' => 'ECA']]])->assertOk();
    $tutorCode = pcbCode($this, $tutorToken);
    $this->postJson("/livret/{$tutorToken}/sign", ['code' => $tutorCode, 'drawing' => sigDrawing()])->assertCreated();

    $page = $page->fresh();
    expect($page->observations['w1'])->toBe('Très investie')
        ->and($page->tutor_signed_at)->not->toBeNull()
        ->and($page->tutor_signer_name)->toBe('Paul MARTIN')
        ->and(app(FollowUpGrid::class)->tree((string) $c->dossier_id, $c->person_id, [FollowUpPage::COMPANY])['types'][0]['competences'][0]['skills'][0]['company'])->toBe('ECA');
    // What the tutor signed never changes afterwards.
    expect(fn () => CompanyPages::saveEntries((string) $c->dossier_id, $c->person_id, '2027-01', ['w1' => 'x']))->toThrow(UserFacingHttpException::class);
});

it('signs only the company page when the centre page was signed on site, and closes the link once nothing is left', function () {
    $c = $this->c;
    $token = pcbToken($c, FollowUpLink::TRAINEE);
    CentrePages::signOnSite((string) $c->dossier_id, $c->person_id, '2027-01', ['w1' => 'Fait au centre'], base64_decode(substr(sigDrawing(), 22)), 'Léa DURAND', '10.0.0.9', 'Tablette');
    // The company page is still to sign: the link stays open.
    $this->get("/livret/{$token}")->assertOk()->assertInertia(fn (Assert $p) => $p->where('pages.1.signed', fn ($s) => str_starts_with($s, 'Signé sur place le ')));

    $code = pcbCode($this, $token);
    $this->postJson("/livret/{$token}/sign", ['code' => $code, 'drawing' => sigDrawing()])->assertCreated();

    $centre = CentrePages::traineeParts((string) $c->dossier_id, $c->person_id)['2027-01'];
    expect(pcbPage($c)->fresh()->trainee_signed_at)->not->toBeNull()
        ->and($centre['on_site'])->toBeTrue()
        ->and($centre['signer_name'])->toBe('Léa DURAND');

    // February: the company page on paper first, then the centre page on site closes the open link.
    Queue::fake();
    $february = CompanyPages::page((string) $c->dossier_id, $c->person_id, '2027-02');
    $link = app(FollowUpLinks::class)->send($february, FollowUpLink::TRAINEE, admin());
    $february->forceFill(['trainee_paper' => true])->save();
    CentrePages::signOnSite((string) $c->dossier_id, $c->person_id, '2027-02', [], base64_decode(substr(sigDrawing(), 22)), 'Léa DURAND', '10.0.0.9', 'Tablette');
    expect($link->fresh()->closed_at)->not->toBeNull();
});

it('serves a link sent before the switch: same address, same code, signed in the follow-up booklet', function () {
    $c = $this->c;
    $plain = Str::random(40);
    $linkId = (string) Str::uuid7();
    // January: the apprentice signed in the apprenticeship booklet, the tutor's link is open with a code asked.
    DB::table('booklet_months')->insert(['id' => (string) Str::uuid7(), 'tenant_id' => $c->tenant_id, 'candidature_id' => $c->id,
        'month' => '2027-01-01', 'place' => 'company', 'apprentice_entries' => json_encode(['w1' => 'Plonge']),
        'apprentice_signed_at' => '2027-02-02 18:00:00', 'apprentice_signer_name' => 'Léa DURAND',
        'created_at' => '2027-02-01 09:00:00', 'updated_at' => '2027-02-02 18:00:00']);
    DB::table('booklet_links')->insert(['id' => $linkId, 'tenant_id' => $c->tenant_id, 'candidature_id' => $c->id, 'month' => '2027-01-01',
        'signer' => 'tutor', 'person_id' => Person::query()->where('last_name', 'Martin')->value('id'), 'email' => 'paul.martin@example.test',
        'signer_name' => 'Paul MARTIN', 'token_hash' => hash('sha256', $plain), 'expires_at' => '2027-03-04 22:59:59',
        'sent_at' => '2027-02-02 18:00:05', 'email_status' => 'sent', 'code_hash' => hash_hmac('sha256', $linkId.'|123456', (string) config('app.key')),
        'code_expires_at' => '2027-02-15 10:05:00', 'code_sent_at' => '2027-02-15 09:58:00', 'code_attempts' => 1,
        'created_at' => '2027-02-02 18:00:05', 'updated_at' => '2027-02-15 08:58:00']);

    Artisan::call('tms:booklets:migrate');

    $this->get("/livret/{$plain}")->assertOk()->assertInertia(fn (Assert $p) => $p->where('part', 'company')->where('signer', 'tutor')
        ->where('pages.0.entries.w1', 'Plonge'));
    $this->postJson("/livret/{$plain}/sign", ['code' => '123456', 'drawing' => sigDrawing()])->assertCreated();

    $page = pcbPage($c)->fresh();
    expect($page->tutor_link_id)->toBe($linkId)
        ->and($page->trainee_signed_at)->not->toBeNull()
        ->and(FollowUpLink::query()->findOrFail($linkId)->closed_at)->not->toBeNull()
        ->and(DB::table('booklet_months')->where('candidature_id', $c->id)->value('tutor_signed_at'))->toBeNull();
});

it('answers the same 404 for an unknown, closed or malformed link', function () {
    $token = pcbToken($this->c, FollowUpLink::TRAINEE);
    FollowUpLink::query()->update(['closed_at' => now()]);

    foreach ([$token, Str::random(40), 'abc'] as $bad) {
        $response = $this->get("/livret/{$bad}");
        expect($response->status())->toBe(404);
    }
    $this->get("/livret/{$token}")->assertInertia(fn (Assert $p) => $p->component('public/follow-up-booklet')->where('state', 'invalid'));
    $this->postJson("/livret/{$token}/save", ['entries' => ['company' => ['w1' => 'x']]])->assertNotFound();
    $this->postJson("/livret/{$token}/code")->assertNotFound();
});

it('shows the apprentice the séances of the centre before he signs, and refuses a month changed since', function () {
    $c = $this->c;
    $ids = [(string) $c->dossier_id, $c->person_id];
    $enrolment = Enrolment::query()->where('dossier_id', $ids[0])->where('person_id', $ids[1])->firstOrFail();
    $seance = Seance::query()->where('training_session_id', $enrolment->training_session_id)->whereBetween('date', ['2027-01-01', '2027-01-31'])->orderBy('date')->firstOrFail();
    $journals = app(SeanceJournals::class);
    $journals->saveWork($seance, 'Entrées froides', [], 0, admin());
    $journals->saveObservation($seance, $ids[0], $ids[1], 'Bonne organisation', admin());
    app(Attendances::class)->record($seance, $enrolment->id, 'present', null, null);

    $token = pcbToken($c, FollowUpLink::TRAINEE);
    $read = null;
    $this->get("/livret/{$token}")->assertOk()->assertInertia(fn (Assert $p) => $p
        ->where('pages.1.journal.rows.0.work', 'Entrées froides')->where('pages.1.journal.rows.0.observation', 'Bonne organisation')
        ->where('pages.1.journal.fingerprint', function ($f) use (&$read) {
            $read = $f;

            return strlen($f) === 64;
        }));
    $journals->saveWork($seance, 'Entrées chaudes', [], 1, admin());

    $code = pcbCode($this, $token);
    $this->postJson("/livret/{$token}/sign", ['code' => $code, 'drawing' => sigDrawing(), 'fingerprint' => $read])->assertStatus(409)
        ->assertJsonPath('message', CentrePages::JOURNAL_CHANGED);
    expect(pcbPage($c)->fresh()->trainee_signed_at)->toBeNull();

    // The same code signs the page read again.
    $now = MonthJournal::one($ids[0], $ids[1], '2027-01')['fingerprint'];
    $this->postJson("/livret/{$token}/sign", ['code' => $code, 'drawing' => sigDrawing(), 'fingerprint' => $now])->assertCreated();
    expect(MonthJournal::one($ids[0], $ids[1], '2027-01')['rows'][0]['work'])->toBe('Entrées chaudes');

    // The tutor never reads the centre part.
    $tutor = pcbToken($c, FollowUpLink::TUTOR);
    expect($this->get("/livret/{$tutor}")->assertOk()->getContent())->not->toContain('chaudes')->not->toContain('Bonne organisation');
});
