<?php

use App\Modules\Admissions\Alternance\AlternanceContract;
use App\Modules\Admissions\Booklet\BookletAnonymisation;
use App\Modules\Admissions\Booklet\BookletLink;
use App\Modules\Admissions\Booklet\BookletMonth;
use App\Modules\Admissions\Booklet\BookletTakeOver;
use App\Modules\Admissions\Booklet\BookletVisit;
use App\Modules\Admissions\Candidatures\Candidature;
use App\Modules\Admissions\Candidatures\CandidatureStatus;
use App\Modules\Admissions\Crm\CandidatureLinks;
use App\Modules\Admissions\Gdpr\CandidatureAnonymisation;
use App\Modules\Admissions\Gdpr\PersonCandidaturesExport;
use App\Modules\Admissions\Gdpr\PurgeStaleCandidatures;
use App\Modules\Core\Companies\Company;
use App\Modules\Core\Tenancy\TenantStorage;
use App\Modules\Sessions\Booklets\FollowUpLink;
use App\Modules\Sessions\Booklets\FollowUpPage;
use App\Modules\Sessions\Booklets\FollowUpVisit;
use App\Modules\Sessions\Gdpr\BookletMerge;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

require_once __DIR__.'/Support/admissions.php';
require_once __DIR__.'/Support/booklet.php';

beforeEach(function () {
    adSetUp();
    Storage::fake('local');
    Queue::fake();
    Company::factory()->default()->create();
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-02-15 10:00', 'Europe/Paris'));
    $this->c = bookletApprentice();
    $this->path = TenantStorage::path('booklet_signatures', 'x.png');
    Storage::disk(TenantStorage::DISK)->put($this->path, 'png');
    // As written by the apprenticeship booklet before the switch.
    $this->link = BookletLink::query()->findOrFail(tkLink($this->c, '2027-01-01', 'tutor', [
        'person_id' => AlternanceContract::query()->value('tutor_person_id'), 'email' => 'paul.martin@example.test', 'sent_at' => null, 'email_status' => 'pending',
    ]));
    tkRow('booklet_months', $this->c, ['month' => '2027-01-01', 'place' => 'company',
        'apprentice_entries' => ['w1' => 'Mise en place du buffet'], 'observations' => ['w1' => 'Très investie'],
        'apprentice_signed_at' => now(), 'apprentice_signature_path' => $this->path, 'apprentice_signer_name' => 'Léa DURAND', 'apprentice_ip' => '10.0.0.1',
        'tutor_signed_at' => now(), 'tutor_signer_name' => 'Paul MARTIN', 'tutor_link_id' => $this->link->id, 'tutor_ip' => '10.0.0.2',
    ]);
    tkRow('booklet_visits', $this->c, ['visited_on' => '2027-02-10', 'points' => 'hygiène']);
});

afterEach(fn () => CarbonImmutable::setTestNow());

it('exports the booklet with the candidature', function () {
    $export = PersonCandidaturesExport::for($this->c->person_id)['candidatures'][0]['livret'];
    expect($export['mois'][0]['travaux_apprenti']['w1'])->toBe('Mise en place du buffet')
        ->and($export['visites'][0]['points'])->toBe('hygiène');
});

it('erases texts, drawings, names and e-mails when the apprentice is anonymised', function () {
    app(CandidatureAnonymisation::class)->anonymise($this->c->fresh());

    $page = BookletMonth::query()->sole();
    expect($page->apprentice_entries)->toBeNull()->and($page->observations)->toBeNull()
        ->and($page->apprentice_signer_name)->toBeNull()->and($page->apprentice_ip)->toBeNull()
        ->and($page->apprentice_signed_at)->not->toBeNull()
        ->and(BookletVisit::query()->sole()->points)->toBeNull()
        ->and($this->link->fresh()->email)->toBeNull()
        ->and($this->link->fresh()->closed_at)->not->toBeNull();
    Storage::disk(TenantStorage::DISK)->assertMissing($this->path);
});

it('erases the name and e-mails of an anonymised tutor, and moves his links on a merge', function () {
    $tutorId = AlternanceContract::query()->value('tutor_person_id');
    app(CandidatureAnonymisation::class)->forPeople([$tutorId]);

    expect(BookletMonth::query()->sole()->tutor_signer_name)->toBeNull()
        ->and(BookletMonth::query()->sole()->apprentice_signer_name)->toBe('Léa DURAND')
        ->and(BookletLink::query()->sole()->email)->toBeNull();

    $other = adPerson('Martin', ['first_name' => 'Paul', 'birth_date' => null]);
    CandidatureLinks::merge('person', $other->id, $tutorId);
    expect(BookletLink::query()->sole()->person_id)->toBe($other->id);
});

it('keeps a drawing the follow-up booklet still shows when the candidature alone is anonymised', function () {
    // The apprentice's signature of the month covers the centre page too (same drawing).
    FollowUpPage::query()->create([
        'dossier_id' => $this->c->dossier_id, 'person_id' => $this->c->person_id, 'part' => FollowUpPage::CENTRE, 'month' => '2027-01-01',
        'trainee_signed_at' => now(), 'trainee_signature_path' => $this->path,
    ]);

    BookletAnonymisation::forCandidature($this->c->id);

    expect(BookletMonth::query()->sole()->apprentice_signature_path)->toBeNull();
    Storage::disk(TenantStorage::DISK)->assertExists($this->path);

    // Once no page shows it any more, the drawing goes.
    FollowUpPage::query()->toBase()->update(['trainee_signature_path' => null]);
    BookletMonth::query()->toBase()->update(['apprentice_signature_path' => $this->path]);
    BookletAnonymisation::forCandidature($this->c->id);
    Storage::disk(TenantStorage::DISK)->assertMissing($this->path);
});

it('keeps a drawing still on an apprenticeship booklet page when a merge drops the follow-up page', function () {
    $keep = adPerson('Durand-Martin');
    FollowUpPage::query()->create([
        'dossier_id' => $this->c->dossier_id, 'person_id' => $keep->id, 'part' => FollowUpPage::CENTRE, 'month' => '2027-01-01',
        'trainee_signed_at' => now(), 'trainee_signature_path' => TenantStorage::path('booklet_signatures', 'kept.png'),
    ]);
    FollowUpPage::query()->create([
        'dossier_id' => $this->c->dossier_id, 'person_id' => $this->c->person_id, 'part' => FollowUpPage::CENTRE, 'month' => '2027-01-01',
        'trainee_signed_at' => now()->subDay(), 'trainee_signature_path' => $this->path,
    ]);

    BookletMerge::merge($keep->id, $this->c->person_id);

    expect(FollowUpPage::query()->where('trainee_signature_path', $this->path)->count())->toBe(0);
    // The company page of the apprenticeship booklet still shows it.
    Storage::disk(TenantStorage::DISK)->assertExists($this->path);
});

it('exports only the rows not taken over by the follow-up booklet (no double)', function () {
    app(BookletTakeOver::class)->run();

    $export = PersonCandidaturesExport::for($this->c->person_id)['candidatures'][0]['livret'];
    expect($export['mois'])->toBe([])
        ->and($export['evaluations'])->toBe([])
        ->and($export['visites'])->toBe([]);
});

it('still anonymises the rows of a candidature without dossier', function () {
    $c = adCandidature();
    $id = (string) Str::uuid7();
    DB::table('booklet_months')->insert(['id' => $id, 'tenant_id' => $c->tenant_id, 'candidature_id' => $c->id, 'month' => '2027-01-01',
        'place' => 'company', 'apprentice_entries' => json_encode(['w1' => 'Plonge']), 'apprentice_signer_name' => 'Léa DURAND',
        'created_at' => now(), 'updated_at' => now()]);
    DB::table('booklet_visits')->insert(['id' => (string) Str::uuid7(), 'tenant_id' => $c->tenant_id, 'candidature_id' => $c->id,
        'visited_on' => '2027-01-20', 'points' => 'Accueil', 'created_at' => now(), 'updated_at' => now()]);

    app(CandidatureAnonymisation::class)->anonymise($c->fresh());

    expect(DB::table('booklet_months')->where('id', $id)->value('apprentice_entries'))->toBeNull()
        ->and(DB::table('booklet_months')->where('id', $id)->value('apprentice_signer_name'))->toBeNull()
        ->and(DB::table('booklet_visits')->where('candidature_id', $c->id)->value('points'))->toBeNull();
});

it('wipes the company part of the parcours taken over when the 2-year purge anonymises a withdrawn candidature', function () {
    $c = $this->c;
    $this->artisan('tms:booklets:migrate')->assertSuccessful();
    $page = FollowUpPage::query()->where('part', FollowUpPage::COMPANY)->where('dossier_id', $c->dossier_id)->sole();
    $page->forceFill(['legal_signed_at' => now(), 'legal_signer_name' => 'Marc DURAND', 'legal_ip' => '10.0.0.3', 'legal_signature_path' => $this->path])->save();
    $centre = FollowUpPage::query()->create(['dossier_id' => $c->dossier_id, 'person_id' => $c->person_id, 'part' => FollowUpPage::CENTRE,
        'month' => '2027-02-01', 'entries' => ['w1' => 'Cours']]);
    Candidature::query()->whereKey($c->id)->toBase()->update(['status' => CandidatureStatus::Withdrawn->value, 'updated_at' => '2024-01-01 09:00:00']);

    expect(app(PurgeStaleCandidatures::class)->run())->toBe(1);

    $page->refresh();
    expect($page->entries)->toBeNull()->and($page->observations)->toBeNull()
        ->and($page->trainee_signer_name)->toBeNull()->and($page->tutor_signer_name)->toBeNull()->and($page->tutor_ip)->toBeNull()
        ->and($page->legal_signer_name)->toBeNull()->and($page->legal_ip)->toBeNull()->and($page->legal_signature_path)->toBeNull()
        ->and($page->trainee_signed_at)->not->toBeNull()->and($page->legal_signed_at)->not->toBeNull()
        ->and(FollowUpLink::query()->whereNotNull('email')->orWhereNotNull('signer_name')->orWhereNull('closed_at')->count())->toBe(0)
        ->and(FollowUpVisit::withTrashed()->whereNotNull('points')->count())->toBe(0)
        ->and(FollowUpVisit::withTrashed()->count())->toBe(1)
        // The centre part is the training's, kept with the dossier.
        ->and($centre->fresh()->entries)->toBe(['w1' => 'Cours']);
    Storage::disk(TenantStorage::DISK)->assertMissing($this->path);
});
