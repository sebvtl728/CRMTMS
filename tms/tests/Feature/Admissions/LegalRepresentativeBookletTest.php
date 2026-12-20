<?php

use App\Exceptions\UserFacingHttpException;
use App\Modules\Admissions\Candidatures\Candidature;
use App\Modules\Core\Audit\AuditLog;
use App\Modules\Core\Companies\Company;
use App\Modules\Core\Tenancy\TenantStorage;
use App\Modules\Core\Todo\TodoSources;
use App\Modules\Crm\Gdpr\Anonymiser;
use App\Modules\Crm\People\Person;
use App\Modules\Sessions\Booklets\CompanyPages;
use App\Modules\Sessions\Booklets\CompanyPdf;
use App\Modules\Sessions\Booklets\FollowUpLink;
use App\Modules\Sessions\Booklets\FollowUpLinks;
use App\Modules\Sessions\Booklets\FollowUpMail;
use App\Modules\Sessions\Booklets\FollowUpPage;
use App\Modules\Sessions\Booklets\SendFollowUpLink;
use App\Modules\Sessions\Booklets\Templates\BookletTemplates;
use App\Modules\Sessions\Gdpr\PersonSessionsExport;
use App\Modules\Sessions\Public\FollowUpBooklets;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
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

/** The apprentice minor until 01/03/2027 (17 in January and February 2027), his legal representative with or without e-mail. */
function lrMinor(Candidature $c, ?string $email = 'marc.durand@example.test'): void
{
    Person::query()->whereKey($c->person_id)->update(['birth_date' => '2009-03-01']);
    $c->forceFill(['legal_representative' => ['last_name' => 'Durand', 'first_name' => 'Marc', 'relationship' => 'Père', 'email' => $email]])->save();
}

function lrPage(Candidature $c, string $month = '2027-01'): FollowUpPage
{
    return CompanyPages::page((string) $c->dossier_id, $c->person_id, $month);
}

function lrToken(FollowUpLink $link): string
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

/** Signs by the link of $token (code read from the last e-mail). */
function lrSign($test, string $token): void
{
    $test->postJson("/livret/{$token}/code")->assertOk();
    $code = null;
    Mail::assertSent(FollowUpMail::class, function (FollowUpMail $mail) use (&$code) {
        if (preg_match('/\b(\d{6})\b/', $mail->text, $m) === 1) {
            $code = $m[1];
        }

        return true;
    });
    $test->postJson("/livret/{$token}/sign", ['code' => $code, 'drawing' => sigDrawing()])->assertCreated();
}

function lrMonth(Candidature $c, string $month = '2027-01'): array
{
    return collect(CompanyPages::months((string) $c->dossier_id, $c->person_id))->firstWhere('month', $month);
}

it('chains a minor apprentice\'s month: apprentice, then his legal representative, then the tutor', function () {
    $c = $this->c;
    lrMinor($c);
    Queue::fake();
    $trainee = app(FollowUpLinks::class)->send(lrPage($c), FollowUpLink::TRAINEE, admin());
    expect(lrMonth($c)['legal_required'])->toBeTrue();
    // The legal representative signs after the apprentice.
    expect(fn () => app(FollowUpLinks::class)->send(lrPage($c), FollowUpLink::LEGAL, admin()))
        ->toThrow(UserFacingHttpException::class, FollowUpLinks::APPRENTICE_FIRST);

    $traineeToken = lrToken($trainee);
    $this->postJson("/livret/{$traineeToken}/save", ['entries' => ['company' => ['w1' => 'Plonge et service']]])->assertOk();
    Queue::fake();
    lrSign($this, $traineeToken);

    $page = lrPage($c)->fresh();
    expect(FollowUpLink::query()->where('follow_up_page_id', $page->id)->where('signer', FollowUpLink::TUTOR)->exists())->toBeFalse();
    $legal = FollowUpLink::query()->where('follow_up_page_id', $page->id)->where('signer', FollowUpLink::LEGAL)->sole();
    expect($legal->email)->toBe('marc.durand@example.test')->and($legal->signer_name)->toBe('Marc DURAND')
        ->and($legal->person_id)->toBe($c->person_id);

    $token = lrToken($legal);
    $response = $this->get("/livret/{$token}")->assertOk()->assertInertia(fn (Assert $p) => $p
        ->where('signer', 'legal')->has('pages', 1)->where('pages.0.place', 'company')
        ->where('pages.0.entries.w1', 'Plonge et service')->where('grid', null));
    expect($response->getContent())->not->toContain($c->number);
    // He reads only: nothing he sends is written.
    $this->postJson("/livret/{$token}/save", ['observations' => ['w1' => 'Rien'], 'entries' => ['company' => ['w1' => 'Changé']]])->assertOk();
    expect(lrPage($c)->fresh())->observations->toBeNull()->and(lrPage($c)->fresh()->entries['w1'])->toBe('Plonge et service');

    (new SendFollowUpLink($legal->id, $token))->handle();
    Mail::assertSent(FollowUpMail::class, fn (FollowUpMail $m) => str_contains($m->text, 'Bonjour Marc') && str_contains($m->text, "/livret/{$token}"));
    Queue::fake();
    lrSign($this, $token);

    $page = lrPage($c)->fresh();
    expect($page->legal_signed_at)->not->toBeNull()->and($page->legal_signer_name)->toBe('Marc DURAND')
        ->and($page->legal_link_id)->toBe($legal->id)
        ->and(Storage::disk('local')->exists($page->legal_signature_path))->toBeTrue()
        ->and(lrMonth($c)['page']['legal']['status'])->toBe('signed');
    // Then the tutor.
    expect(FollowUpLink::query()->where('follow_up_page_id', $page->id)->where('signer', FollowUpLink::TUTOR)->whereNull('closed_at')->exists())->toBeTrue();
    // The name of the legal representative never goes to the journal in clear.
    expect(AuditLog::query()->where('auditable_id', $page->id)->get()->pluck('new_values')->map(fn ($v) => json_encode($v))->implode(' '))->not->toContain('Marc DURAND');
});

it('asks nothing of a legal representative for an adult apprentice', function () {
    $c = $this->c; // born in 2004
    Queue::fake();
    $trainee = app(FollowUpLinks::class)->send(lrPage($c), FollowUpLink::TRAINEE, admin());
    $traineeToken = lrToken($trainee);
    Queue::fake();
    lrSign($this, $traineeToken);

    $page = lrPage($c)->fresh();
    expect(lrMonth($c)['legal_required'])->toBeFalse()
        ->and(FollowUpLink::query()->where('follow_up_page_id', $page->id)->where('signer', FollowUpLink::LEGAL)->exists())->toBeFalse()
        ->and(FollowUpLink::query()->where('follow_up_page_id', $page->id)->where('signer', FollowUpLink::TUTOR)->exists())->toBeTrue()
        ->and(fn () => app(FollowUpLinks::class)->send($page, FollowUpLink::LEGAL, admin()))->toThrow(UserFacingHttpException::class, FollowUpLinks::NO_LEGAL);
});

it('sends the tutor at once when the legal representative has no e-mail, and lists it in « À traiter »', function () {
    $c = $this->c;
    lrMinor($c, null);
    Queue::fake();
    $trainee = app(FollowUpLinks::class)->send(lrPage($c), FollowUpLink::TRAINEE, admin());
    $traineeToken = lrToken($trainee);
    Queue::fake();
    lrSign($this, $traineeToken);

    $page = lrPage($c)->fresh();
    expect(FollowUpLink::query()->where('follow_up_page_id', $page->id)->where('signer', FollowUpLink::TUTOR)->exists())->toBeTrue()
        ->and(FollowUpLink::query()->where('follow_up_page_id', $page->id)->where('signer', FollowUpLink::LEGAL)->exists())->toBeFalse()
        ->and(collect(TodoSources::for(admin(twoFactor: true)))->firstWhere('key', 'sessions.booklet_legal')['count'] ?? null)->toBe(1)
        ->and(fn () => app(FollowUpLinks::class)->send($page, FollowUpLink::LEGAL, admin()))->toThrow(UserFacingHttpException::class, FollowUpLinks::NO_EMAIL_LEGAL);

    // He may sign later (here on paper): nothing is left to do.
    CompanyPages::markPaper((string) $c->dossier_id, $c->person_id, '2027-01', FollowUpLink::LEGAL, admin());
    expect(lrMonth($c)['page']['legal']['status'])->toBe('paper')
        ->and(collect(TodoSources::for(admin(twoFactor: true)))->firstWhere('key', 'sessions.booklet_legal')['count'] ?? null)->toBe(0);
});

it('prints a legal representative box only for a minor, and how each part was signed', function () {
    $c = $this->c;
    [$d, $p] = [(string) $c->dossier_id, $c->person_id];
    $path = TenantStorage::path('booklet_signatures', 'lea.png');
    Storage::disk(TenantStorage::DISK)->put($path, 'png');
    lrPage($c)->forceFill(['entries' => ['w1' => 'Plonge'], 'trainee_signed_at' => '2027-02-01 09:30:00+01', 'trainee_signature_path' => $path,
        'trainee_signer_name' => 'Léa DURAND', 'trainee_link_id' => (string) str()->uuid(), 'tutor_paper' => true])->save();
    $html = fn () => app(CompanyPdf::class)->html(app(CompanyPdf::class)->data($d, $p, FollowUpBooklets::companyPdfHeader($d, $p)['data']), BookletTemplates::content(app(BookletTemplates::class)->default()));

    $adult = $html();
    expect($adult)->not->toContain('Représentant légal</th>')
        ->toContain('Signé en ligne le 01/02/2027 à 09:30 par Léa DURAND')
        ->toContain('Signé sur papier')
        ->toContain('Aucune visite enregistrée.')
        // Nothing left blank to fill by hand.
        ->not->toContain('class="write')
        ->not->toContain('<td class="visit"></td>');

    lrMinor($c);
    expect($html())->toContain('Représentant légal</th>')->toContain('Non signée');
});

it('wipes the legal representative\'s name, drawing and browser with the apprentice, and exports his signature', function () {
    $c = $this->c;
    lrMinor($c);
    $path = TenantStorage::path('booklet_signatures', 'marc.png');
    Storage::disk(TenantStorage::DISK)->put($path, 'png');
    lrPage($c)->forceFill(['legal_signed_at' => now(), 'legal_signature_path' => $path, 'legal_signer_name' => 'Marc DURAND', 'legal_ip' => '10.0.0.2', 'legal_agent' => 'Mobile'])->save();

    FollowUpLink::query()->create(['follow_up_page_id' => lrPage($c)->id, 'signer' => FollowUpLink::LEGAL, 'person_id' => $c->person_id,
        'email' => 'marc.durand@example.test', 'signer_name' => 'Marc DURAND', 'token_hash' => hash('sha256', 'x'), 'expires_at' => now()->addDays(10)]);

    $export = PersonSessionsExport::for($c->person_id);
    $legalLink = collect($export['liens_livrets'])->firstWhere('signataire', 'representant_legal');
    // A third party: his name and the date of his signature, never his address.
    expect(json_encode($export))->toContain('Marc DURAND')->not->toContain('marc.durand@example.test')
        ->and($legalLink)->not->toHaveKey('email')
        ->and($legalLink['nom'])->toBe('Marc DURAND');

    app(Anonymiser::class)->anonymise(Person::query()->findOrFail($c->person_id), 'manual');
    $page = lrPage($c)->fresh();
    expect($page->legal_signer_name)->toBeNull()->and($page->legal_signature_path)->toBeNull()
        ->and($page->legal_ip)->toBeNull()->and($page->legal_agent)->toBeNull()
        ->and($page->legal_signed_at)->not->toBeNull()
        ->and(Storage::disk('local')->exists($path))->toBeFalse();
});
