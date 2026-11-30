<?php

use App\Modules\Admissions\Alternance\AlternanceContract;
use App\Modules\Admissions\Booklet\ApprenticeshipHeader;
use App\Modules\Admissions\Booklet\BookletController;
use App\Modules\Admissions\Booklet\BookletGrid;
use App\Modules\Admissions\Booklet\BookletPdf;
use App\Modules\Admissions\Booklet\BookletSettings;
use App\Modules\Core\Companies\Company;
use App\Modules\Core\Tenancy\TenantStorage;
use App\Modules\Sessions\Booklets\CentrePages;
use App\Modules\Sessions\Booklets\CompanyPages;
use App\Modules\Sessions\Booklets\CompanyPdf;
use App\Modules\Sessions\Booklets\FollowUpGrid;
use App\Modules\Sessions\Booklets\FollowUpPage;
use App\Modules\Sessions\Booklets\FollowUpVisits;
use App\Modules\Sessions\Public\FollowUpBooklets;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

require_once __DIR__.'/Support/admissions.php';
require_once __DIR__.'/Support/booklet.php';

beforeEach(function () {
    adSetUp();
    Storage::fake('local');
    Company::factory()->default()->create(['name' => 'CAP FORMATION', 'phone' => '02 28 44 32 14']);
    config(['documents.gotenberg_url' => 'http://gotenberg:3000']);
    $this->html = [];
    $this->merged = 0;
    Http::fake(['gotenberg:3000/*' => function (HttpRequest $request) {
        if (str_ends_with($request->url(), '/merge')) {
            $this->merged++;

            return Http::response('%PDF-1.7 livret complet', 200, ['Content-Type' => 'application/pdf']);
        }
        foreach ($request->data() as $part) {
            if (($part['filename'] ?? null) === 'index.html') {
                $this->html[] = $part['contents'];
            }
        }

        return Http::response('%PDF-1.7 partie', 200, ['Content-Type' => 'application/pdf']);
    }]);
});

it('prints the booklet already filled: partners, pathway, planning, monthly pages and grids', function () {
    BookletSettings::save(['team' => [['role' => 'Responsable de formation', 'name' => 'Franck Gardie-Rondeau', 'phone' => null, 'email' => null]], 'director_note' => 'Fabrice Robert, directeur général']);
    $c = bookletApprentice();
    $this->html = []; // the alternance convention issued with the dossier is not the booklet

    $response = $this->actingAs(admin(twoFactor: true))->get("/admissions/candidatures/{$c->id}/livret.pdf")->assertOk();

    expect($response->headers->get('Content-Type'))->toBe('application/pdf')
        ->and($response->headers->get('Content-Disposition'))->toContain('livret-apprentissage-')
        ->and($this->merged)->toBe(0)
        ->and($this->html)->toHaveCount(1);
    $html = $this->html[0];
    $missing = array_values(array_filter([
        'Employé polyvalent en restauration', 'Léa', 'DURAND', '3 rue des Lilas 44000 Nantes', '06 11 22 33 44',
        'Marc', 'Père', 'Hôtel du Parc', 'Paul Martin', 'paul.martin@example.test', 'AKTO', 'CAP FORMATION',
        'Franck Gardie-Rondeau', 'Fabrice Robert, directeur général', 'Laurent Cauret', 'Pratique culinaire',
        'Mise en place', 'Dressage', 'Janvier 2027', 'Février 2027', 'Mars 2027', 'Travaux effectués en entreprise',
        'Travaux effectués en centre de formation', 'Réaliser la mise en place des entrées', 'Peser les produits',
        '04/01/2027', '31/03/2027',
    ], fn (string $text) => ! str_contains($html, e($text))));
    expect($missing)->toBe([]);
    // Centre pages only for the months with séances: January (8 h) and February (4 h), not March.
    expect(substr_count($html, 'Travaux effectués en centre de formation'))->toBe(2)
        ->and(substr_count($html, 'Travaux effectués en entreprise'))->toBe(3)
        ->and($html)->toContain('12 h');
});

it('merges the annexes of the organisme after the pathway and before the monthly pages', function () {
    $this->actingAs(admin(twoFactor: true));
    BookletSettings::addAnnex('Règlement intérieur', UploadedFile::fake()->createWithContent('r.pdf', "%PDF-1.4\nannexe"));
    $c = bookletApprentice();
    $this->html = []; // the alternance convention issued with the dossier is not the booklet

    $this->get("/admissions/candidatures/{$c->id}/livret.pdf")->assertOk()->assertContent('%PDF-1.7 livret complet');
    expect($this->merged)->toBe(1)->and($this->html)->toHaveCount(2)
        ->and($this->html[0])->toContain('Planning')->and($this->html[0])->not->toContain('Travaux effectués')
        ->and($this->html[1])->toContain('Travaux effectués en entreprise');
});

it('needs a dossier and the right to see the candidature', function () {
    $c = adCandidature();
    $this->actingAs(admin(twoFactor: true))->get("/admissions/candidatures/{$c->id}/livret.pdf")
        ->assertStatus(409)->assertSee(BookletController::NO_DOSSIER);
    $this->actingAs(adUser(['crm.opportunities.view' => null]))->get("/admissions/candidatures/{$c->id}/livret.pdf")->assertNotFound();
});

it('prints what was typed: weeks, observations, visa, marks and visits', function () {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-02-15 10:00', 'Europe/Paris'));
    $c = bookletApprentice();
    $this->html = []; // the alternance convention issued with the dossier is not the booklet
    $trainer = bookletTrainerUser('Cauret');
    [$d, $p] = [(string) $c->dossier_id, $c->person_id];
    CompanyPages::page($d, $p, '2027-01')->forceFill(['entries' => ['w1' => 'Mise en place du buffet'], 'observations' => ['w1' => 'Très investie']])->save();
    CentrePages::saveObservations($d, $p, '2027-01', ['w2' => 'Bonne technique'], $trainer);
    CentrePages::visa($d, $p, '2027-01', $trainer);
    $grid = app(FollowUpGrid::class);
    $key = $grid->tree($d, $p, [FollowUpPage::CENTRE])['types'][0]['competences'][0]['skills'][0]['key'];
    $grid->set($d, $p, $key, FollowUpPage::CENTRE, 'ECA', $trainer);
    FollowUpVisits::create($d, $p, ['visited_on' => '2027-02-10', 'points' => 'Points abordés : hygiène'], $trainer);

    $this->actingAs($trainer)->get("/livrets/{$d}/{$p}/apprentissage.pdf")->assertOk()
        ->assertHeader('Content-Disposition', 'inline; filename="'.ApprenticeshipHeader::fileName($c).'"');
    $html = $this->html[0];
    expect($html)->toContain('Mise en place du buffet')->toContain('Très investie')->toContain('Bonne technique')
        ->toContain('Visé par '.e($trainer->name).' le 15/02/2027')
        ->toContain('<td class="mark">X</td>')
        ->toContain('10/02/2027')->toContain('Points abordés : hygiène');
    CarbonImmutable::setTestNow();
});

it('prints the drawing and the time of an online signature, or « Signé sur papier »', function () {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-02-15 10:00', 'Europe/Paris'));
    $c = bookletApprentice();
    $this->html = []; // the alternance convention issued with the dossier is not the booklet
    $path = TenantStorage::path('booklet_signatures', 'test.png');
    Storage::disk(TenantStorage::DISK)->put($path, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg=='));
    CompanyPages::page((string) $c->dossier_id, $c->person_id, '2027-01')->forceFill([
        'trainee_signed_at' => '2027-02-01 09:30:00+01', 'trainee_signature_path' => $path, 'trainee_signer_name' => 'Léa DURAND', 'tutor_paper' => true,
    ])->save();

    $this->actingAs(admin(twoFactor: true))->get("/admissions/candidatures/{$c->id}/livret.pdf")->assertOk();
    expect($this->html[0])->toContain('data:image/png;base64,iVBOR')
        ->toContain('Signé en ligne le 01/02/2027 à 09:30')
        ->toContain('Signé sur papier');
    CarbonImmutable::setTestNow();
});

it('gives the template the same data as before the switch, for a booklet taken over', function () {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-02-15 10:00', 'Europe/Paris'));
    BookletSettings::save(['team' => [['role' => 'Responsable de formation', 'name' => 'Franck Gardie-Rondeau', 'phone' => null, 'email' => null]], 'director_note' => 'Fabrice Robert']);
    $c = bookletApprentice();
    $trainer = bookletTrainerUser('Cauret');
    [$d, $p] = [(string) $c->dossier_id, $c->person_id];
    $path = TenantStorage::path('booklet_signatures', 'old.png');
    Storage::disk(TenantStorage::DISK)->put($path, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg=='));
    $row = fn (string $table, array $values) => DB::table($table)->insert(['id' => (string) Str::uuid7(), 'tenant_id' => $c->tenant_id, 'candidature_id' => $c->id,
        'created_at' => '2027-01-31 09:00:00', 'updated_at' => '2027-02-05 09:00:00', ...array_map(fn ($v) => is_array($v) ? json_encode($v) : $v, $values)]);
    // As written by the apprenticeship booklet before the switch.
    $row('booklet_months', ['month' => '2027-01-01', 'place' => 'company', 'apprentice_entries' => ['w1' => 'Mise en place'], 'observations' => ['w1' => 'Très investie'],
        'apprentice_signed_at' => '2027-02-02 18:00:00', 'apprentice_signature_path' => $path, 'apprentice_signer_name' => 'Léa DURAND',
        'tutor_paper' => true, 'visa_by' => $trainer->id, 'visa_at' => '2027-02-05 09:00:00']);
    $row('booklet_months', ['month' => '2027-02-01', 'place' => 'company', 'apprentice_entries' => ['w2' => 'Desserts']]);
    $key = app(BookletGrid::class)->tree($c)['types'][0]['competences'][0]['skills'][0]['key'];
    $row('booklet_evaluations', ['skill_key' => $key, 'side' => 'company', 'level' => 'ECA']);
    $row('booklet_visits', ['visited_on' => '2027-01-20', 'points' => 'Bonne intégration', 'trainer_user_id' => $trainer->id, 'created_by' => $trainer->id]);
    CentrePages::saveObservations($d, $p, '2027-01', ['w2' => 'Bonne technique'], $trainer);
    $contract = AlternanceContract::query()->where('candidature_id', $c->id)->firstOrFail();
    $before = (fn () => $this->data($c, $contract))->call(app(BookletPdf::class));

    Artisan::call('tms:booklets:migrate');

    $after = app(CompanyPdf::class)->data($d, $p, FollowUpBooklets::companyPdfHeader($d, $p)['data']);
    // What « zéro papier » added since (the legal representative's box, how each part was signed,
    // the visit signatures) is left out of the comparison: the data of before is all there, unchanged.
    $after['months'] = array_map(fn (array $m) => [...$m, 'pages' => array_map(fn (array $page) => array_map(
        fn ($v) => is_array($v) && array_key_exists('on_site', $v) ? array_diff_key($v, ['on_site' => 1]) : $v,
        array_diff_key($page, ['legal' => 1]),
    ), $m['pages'])], $after['months']);
    $after['visits'] = array_map(fn (array $v) => array_diff_key($v, ['signed' => 1, 'tutor' => 1, 'trainee' => 1]), $after['visits']);
    expect(array_keys($after))->toEqualCanonicalizing(array_keys($before))
        ->and($after['months'])->toEqual($before['months'])
        ->and($after['grid'])->toEqual($before['grid'])
        ->and($after['visits'])->toEqual($before['visits'])
        ->and(array_diff_key($after, ['months' => 1, 'grid' => 1, 'visits' => 1]))->toEqual(array_diff_key($before, ['months' => 1, 'grid' => 1, 'visits' => 1]))
        ->and($after['months'][0]['pages']['company']['apprentice']['status'])->toBe('signed')
        ->and($after['grid'][0]['competences'][0]['skills'][0]['company'])->toBe('ECA');
    CarbonImmutable::setTestNow();
});
