<?php

use App\Modules\Core\Automation\AutomationSends;
use App\Modules\Core\Tenancy\TenantStorage;
use App\Modules\Crm\Gdpr\Anonymiser;
use App\Modules\Crm\People\Person;
use App\Modules\Crm\Public\FicheLinks;
use App\Modules\Sessions\Booklets\CentrePages;
use App\Modules\Sessions\Booklets\CompanyPages;
use App\Modules\Sessions\Booklets\FollowUpLink;
use App\Modules\Sessions\Booklets\FollowUpLinks;
use App\Modules\Sessions\Booklets\FollowUpPage;
use App\Modules\Sessions\Booklets\FollowUpVisit;
use App\Modules\Sessions\Booklets\FollowUpVisits;
use App\Modules\Sessions\Gdpr\PersonSessionsExport;
use App\Modules\Sessions\Public\FollowUpBooklets;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

require_once __DIR__.'/../Support/lot2a.php';
require_once __DIR__.'/../Support/planning.php';
require_once __DIR__.'/../Support/booklets.php';

beforeEach(function () {
    plSetUp();
    Queue::fake();
    Storage::fake('local');
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-10-15 10:00', 'Europe/Paris'));

    $training = l2Training();
    $training->forceFill(['follow_up_booklet' => true])->save();
    $this->dossier = l2Dossier(null, $training);
    $this->apprentice = Person::query()->create(['first_name' => 'Léa', 'last_name' => 'Durand', 'email' => 'lea.durand@example.test']);
    $session = plSession('2026-09-01', '2026-10-31');
    plSeance(plModule($session), '2026-09-10', '09:00', '12:00');
    l2Enrol($this->dossier, $session, $this->apprentice);
    $this->tutor = Person::query()->create(['first_name' => 'Paul', 'last_name' => 'Martin', 'email' => 'paul.martin@example.test']);
    fbContract($this->dossier, $this->apprentice->id, '2026-09-01', '2027-08-31', $this->tutor->id, $training->id);

    // September: the apprentice signed (one drawing for the company and the centre pages), the tutor signed by his link.
    $links = app(FollowUpLinks::class);
    $this->page = CompanyPages::page($this->dossier->id, $this->apprentice->id, '2026-09');
    $this->drawing = TenantStorage::path('booklet_signatures', 'lea.png');
    $this->tutorDrawing = TenantStorage::path('booklet_signatures', 'paul.png');
    Storage::disk(TenantStorage::DISK)->put($this->drawing, 'png');
    Storage::disk(TenantStorage::DISK)->put($this->tutorDrawing, 'png');
    $this->tutorLink = $links->send($this->page, FollowUpLink::TUTOR, admin(true));
    $this->page->forceFill([
        'entries' => ['w1' => 'Mise en place du buffet'], 'observations' => ['w1' => 'Très investie'],
        'trainee_signed_at' => now(), 'trainee_signature_path' => $this->drawing, 'trainee_signer_name' => 'Léa DURAND', 'trainee_ip' => '10.0.0.1',
        'tutor_signed_at' => now(), 'tutor_signature_path' => $this->tutorDrawing, 'tutor_signer_name' => 'Paul MARTIN', 'tutor_ip' => '10.0.0.2',
        'tutor_link_id' => $this->tutorLink->id, 'visa_by' => admin()->id, 'visa_at' => now(),
    ])->save();
    FollowUpLinks::close($this->page, FollowUpLink::TUTOR);
    CentrePages::signTrainee($this->dossier->id, $this->apprentice->id, '2026-09', [
        'signed_at' => now(), 'signature_path' => $this->drawing, 'signer_name' => 'Léa DURAND', 'ip' => '10.0.0.1', 'agent' => 'test', 'link_id' => null,
    ]);
    // October: the apprentice's link left open.
    $this->openLink = $links->send(CompanyPages::page($this->dossier->id, $this->apprentice->id, '2026-10'), FollowUpLink::TRAINEE, admin(true));
    $this->visit = FollowUpVisits::create($this->dossier->id, $this->apprentice->id, ['visited_on' => '2026-10-01', 'points' => 'Hygiène et sécurité'], admin(true));
    $deleted = FollowUpVisits::create($this->dossier->id, $this->apprentice->id, ['visited_on' => '2026-09-20', 'points' => 'Premier contact'], admin(true));
    FollowUpVisits::delete($this->dossier->id, $this->apprentice->id, $deleted->id, admin(true));
});

afterEach(fn () => CarbonImmutable::setTestNow());

it('wipes the apprentice\'s texts, signatures, visit points and link addresses, the months, dates, visas kept', function () {
    app(Anonymiser::class)->anonymise($this->apprentice, 'manual');

    $page = $this->page->fresh();
    expect($page->entries)->toBeNull()->and($page->observations)->toBeNull()
        ->and($page->trainee_signer_name)->toBeNull()->and($page->trainee_ip)->toBeNull()->and($page->trainee_signature_path)->toBeNull()
        ->and($page->trainee_signed_at)->not->toBeNull()->and($page->tutor_signed_at)->not->toBeNull()
        ->and($page->visa_at)->not->toBeNull()->and($page->month->format('Y-m'))->toBe('2026-09')
        ->and(FollowUpVisit::withTrashed()->whereNotNull('points')->count())->toBe(0)
        ->and(FollowUpVisit::withTrashed()->count())->toBe(2)
        ->and($this->visit->fresh()->visited_on->toDateString())->toBe('2026-10-01')
        ->and(FollowUpLink::query()->whereNotNull('email')->count())->toBe(0)
        ->and($this->openLink->fresh()->closed_at)->not->toBeNull();
    // The drawing shared by the company and the centre pages: gone once.
    Storage::disk(TenantStorage::DISK)->assertMissing($this->drawing);
});

it('keeps the shared drawing while a page of the former apprenticeship booklet still shows it', function () {
    FollowUpBooklets::registerDrawingsInUse(fn (array $paths): array => array_values(array_intersect($paths, [$this->drawing])));

    app(Anonymiser::class)->anonymise($this->apprentice, 'manual');

    expect($this->page->fresh()->trainee_signature_path)->toBeNull();
    Storage::disk(TenantStorage::DISK)->assertExists($this->drawing);
});

it('wipes the name, drawing and address of an anonymised tutor on the company pages he signed', function () {
    app(Anonymiser::class)->anonymise($this->tutor, 'manual');

    $page = $this->page->fresh();
    expect($page->tutor_signer_name)->toBeNull()->and($page->tutor_ip)->toBeNull()->and($page->tutor_signature_path)->toBeNull()
        ->and($page->tutor_signed_at)->not->toBeNull()
        ->and($page->trainee_signer_name)->toBe('Léa DURAND')
        ->and($this->tutorLink->fresh()->email)->toBeNull();
    Storage::disk(TenantStorage::DISK)->assertMissing($this->tutorDrawing);
    Storage::disk(TenantStorage::DISK)->assertExists($this->drawing);
});

it('exports the company pages and the visits of the apprentice', function () {
    $export = PersonSessionsExport::for($this->apprentice->id);

    expect(collect($export['livrets'])->where('partie', 'entreprise')->pluck('mois')->all())->toBe(['2026-09', '2026-10'])
        ->and(collect($export['livrets'])->firstWhere('partie', 'entreprise')['travaux_stagiaire'])->toBe(['w1' => 'Mise en place du buffet'])
        ->and($export['visites_livrets'])->toBe([['date' => '2026-10-01', 'points' => 'Hygiène et sécurité', 'signe_par_tuteur_le' => null, 'nom_signature_tuteur' => null, 'signe_par_apprenti_le' => null, 'nom_signature_apprenti' => null]]);
});

it('merges the company pages of two people: nothing signed is lost, the links follow, one open link', function () {
    // The kept person typed September too, and has an open link of October.
    $keep = Person::query()->create(['first_name' => 'Léa', 'last_name' => 'Durand-Martin', 'email' => 'lea.dm@example.test']);
    $kept = FollowUpPage::query()->create(['dossier_id' => $this->dossier->id, 'person_id' => $keep->id, 'part' => FollowUpPage::COMPANY,
        'month' => '2026-09-01', 'entries' => ['w2' => 'Service du midi']]);
    $october = FollowUpPage::query()->create(['dossier_id' => $this->dossier->id, 'person_id' => $keep->id, 'part' => FollowUpPage::COMPANY, 'month' => '2026-10-01']);
    CarbonImmutable::setTestNow(now()->subDay());
    $older = FollowUpLink::query()->create(['follow_up_page_id' => $october->id, 'signer' => FollowUpLink::TRAINEE, 'person_id' => $keep->id,
        'email' => 'lea.dm@example.test', 'token_hash' => hash('sha256', 'older'), 'expires_at' => now()->addDays(20)]);
    CarbonImmutable::setTestNow(now()->addDay());
    $droppedOctober = $this->openLink->follow_up_page_id;
    AutomationSends::claim(AutomationSends::BOOKLET, $droppedOctober, FollowUpLink::TRAINEE);

    FicheLinks::merge('person', $keep->id, $this->apprentice->id);

    $page = FollowUpPage::query()->where('person_id', $keep->id)->where('part', FollowUpPage::COMPANY)->where('month', '2026-09-01')->sole();
    expect($page->id)->toBe($kept->id)
        ->and($page->entries)->toEqualCanonicalizing(['w1' => 'Mise en place du buffet', 'w2' => 'Service du midi'])
        ->and($page->trainee_signer_name)->toBe('Léa DURAND')
        ->and($page->tutor_link_id)->toBe($this->tutorLink->id)
        ->and($page->visa_at)->not->toBeNull()
        ->and(FollowUpPage::query()->where('person_id', $this->apprentice->id)->count())->toBe(0)
        // The links are kept, on the kept pages; one open link per page and signer (the older closed).
        ->and($this->tutorLink->fresh()?->follow_up_page_id)->toBe($kept->id)
        ->and($this->openLink->fresh()?->follow_up_page_id)->toBe($october->id)
        ->and($this->openLink->fresh()->closed_at)->toBeNull()
        ->and($older->fresh()->closed_at)->not->toBeNull()
        // Nothing sent twice: the claim follows the page.
        ->and(AutomationSends::claim(AutomationSends::BOOKLET, $october->id, FollowUpLink::TRAINEE))->toBeFalse()
        // The visits follow the person.
        ->and(FollowUpVisit::withTrashed()->where('person_id', $keep->id)->count())->toBe(2);
    Storage::disk(TenantStorage::DISK)->assertExists($this->drawing);
});
