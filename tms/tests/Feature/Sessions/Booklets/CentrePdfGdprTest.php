<?php

use App\Modules\Catalogue\Training;
use App\Modules\Core\Access\AccessScope;
use App\Modules\Core\Companies\Company;
use App\Modules\Core\Tenancy\TenantStorage;
use App\Modules\Crm\Gdpr\Anonymiser;
use App\Modules\Crm\People\Person;
use App\Modules\Sessions\Booklets\FollowUpEvaluation;
use App\Modules\Sessions\Booklets\FollowUpPage;
use App\Modules\Sessions\Booklets\Templates\BookletKind;
use App\Modules\Sessions\Booklets\Templates\BookletTemplates;
use App\Modules\Sessions\Booklets\Templates\TemplateParts;
use App\Modules\Sessions\Dossiers\Dossier;
use App\Modules\Sessions\Gdpr\BookletAnonymisation;
use App\Modules\Sessions\Gdpr\FicheReferences;
use App\Modules\Sessions\Gdpr\PersonSessionsExport;
use App\Modules\Sessions\Permissions;
use App\Modules\Sessions\Public\Paperwork;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/../Support/lot2a.php';
require_once __DIR__.'/../Support/planning.php';

beforeEach(function () {
    plSetUp();
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-10-15 10:00', 'Europe/Paris'));
    Storage::fake('local');
    Company::factory()->default()->create(['name' => 'CAP FORMATION']);
    config(['documents.gotenberg_url' => 'http://gotenberg:3000']);
    $this->html = [];
    Http::fake(['gotenberg:3000/*' => function (HttpRequest $request) {
        foreach ($request->data() as $part) {
            if (($part['filename'] ?? null) === 'index.html') {
                $this->html[] = $part['contents'];
            }
        }

        return Http::response('%PDF-1.7 centre', 200, ['Content-Type' => 'application/pdf']);
    }]);

    $training = l2Training();
    $training->forceFill(['follow_up_booklet' => true, 'competences' => [['title' => 'Accueil', 'competences' => [['title' => 'Recevoir le client', 'skills' => ['Saluer']]]]]])->save();
    $this->dossier = l2Dossier(null, $training);
    $this->person = Person::query()->create(['first_name' => 'Léa', 'last_name' => 'Durand']);
    $session = plSession('2026-09-01', '2026-09-30');
    plSeance(plModule($session), '2026-09-10', '09:00', '12:00');
    $this->enrolment = l2Enrol($this->dossier, $session, $this->person);

    $this->path = TenantStorage::path('booklet_signatures', 'lea.png');
    Storage::disk(TenantStorage::DISK)->put($this->path, 'png-bytes');
    $this->page = FollowUpPage::query()->create([
        'dossier_id' => $this->dossier->id, 'person_id' => $this->person->id, 'part' => FollowUpPage::CENTRE, 'month' => '2026-09-01',
        'entries' => ['w1' => 'Accueil de la clientèle'], 'observations' => ['w1' => 'Très bon mois'],
        'trainee_signed_at' => now(), 'trainee_signature_path' => $this->path, 'trainee_signer_name' => 'Léa Durand',
        'trainee_ip' => '10.0.0.1', 'trainee_agent' => 'Firefox', 'visa_at' => now(),
    ]);
});

afterEach(fn () => CarbonImmutable::setTestNow());

it('prints the centre booklet with months, hours, texts, signature and visa', function () {
    $ids = "{$this->dossier->id}/{$this->person->id}";
    $this->actingAs(admin(true));

    $response = $this->get("/livrets/{$ids}/centre.pdf")->assertOk();

    expect($response->headers->get('Content-Type'))->toBe('application/pdf')
        ->and($response->headers->get('Content-Disposition'))->toContain('livret-de-suivi-centre-')
        ->and(implode('', $this->html))->toContain('Septembre 2026')->toContain('3 h')->toContain('Très bon mois')
        ->toContain('Accueil de la clientèle')->toContain('Visé')->toContain('Saluer')
        ->toContain('data:image/png;base64,'.base64_encode('png-bytes'));
});

it('escapes what is typed and refuses a booklet without centre part or out of scope', function () {
    $this->page->forceFill(['observations' => ['w1' => '<script>alert(1)</script>']])->save();
    $this->actingAs(admin(true))->get("/livrets/{$this->dossier->id}/{$this->person->id}/centre.pdf")->assertOk();
    expect(implode('', $this->html))->not->toContain('<script>alert')->toContain('&lt;script&gt;');

    // A booklet without centre part (switch off, no centre page saved): 409.
    Training::query()->update(['follow_up_booklet' => false]);
    Paperwork::registerAlternanceDossiers(fn () => Dossier::query()->whereKey($this->dossier->id)->select('id')->toBase());
    $this->get("/livrets/{$this->dossier->id}/{$this->person->id}/centre.pdf")->assertOk();
    $this->page->delete();
    $this->get("/livrets/{$this->dossier->id}/{$this->person->id}/centre.pdf")->assertStatus(409);

    $this->get("/livrets/{$this->dossier->id}/".Str::uuid7().'/centre.pdf')->assertNotFound();
    $this->actingAs(l2User([Permissions::SESSIONS_VIEW => AccessScope::All]))->get("/livrets/{$this->dossier->id}/{$this->person->id}/centre.pdf")->assertForbidden();
});

dataset('profile lost', [
    'training unticked' => [fn () => Training::query()->update(['follow_up_booklet' => false])],
    'enrolment cancelled' => [fn () => test()->enrolment->newQuery()->whereKey(test()->enrolment->id)->toBase()->update(['status' => 'cancelled'])],
]);

it('keeps a visaed centre page reachable, read only, once the profile is lost', function (Closure $lose) {
    $ids = "{$this->dossier->id}/{$this->person->id}";
    $this->actingAs(admin(true));
    $lose();

    $this->get('/livrets')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('rows', 1)->where('rows.0.dossier_id', $this->dossier->id)->where('rows.0.person_id', $this->person->id));
    $this->get("/livrets/{$ids}")->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('tabs', ['centre', 'grille'])->where('tab', 'centre')
        ->where('centre', ['shown' => true, 'editable' => false])
        ->has('months', 1)->where('months.0.month', '2026-09')
        ->where('months.0.page.observations.w1', 'Très bon mois')
        ->whereNot('months.0.page.visa', null));
    $this->get("/livrets/{$ids}/centre.pdf")->assertOk();
    expect(implode('', $this->html))->toContain('Très bon mois');

    $this->delete("/livrets/{$ids}/mois/2026-09/visa")->assertStatus(409);
    $this->post("/livrets/{$ids}/mois/2026-09/visa")->assertStatus(409);
    $this->put("/livrets/{$ids}/mois/2026-09/observations", ['observations' => ['w1' => 'Autre']])->assertStatus(409);
    expect($this->page->fresh()->visa_at)->not->toBeNull()->and($this->page->fresh()->observations['w1'])->toBe('Très bon mois');
})->with('profile lost');

it('wipes texts, names, addresses and drawings of the person pages and keeps months, visa and marks', function () {
    FollowUpEvaluation::query()->create(['dossier_id' => $this->dossier->id, 'person_id' => $this->person->id, 'skill_key' => str_repeat('a', 64), 'side' => 'centre', 'level' => 'A']);

    BookletAnonymisation::scrub([$this->person->id]);

    $page = $this->page->fresh();
    expect($page->entries)->toBeNull()->and($page->observations)->toBeNull()
        ->and($page->trainee_signer_name)->toBeNull()->and($page->trainee_ip)->toBeNull()->and($page->trainee_agent)->toBeNull()
        ->and($page->trainee_signature_path)->toBeNull()
        ->and($page->trainee_signed_at)->not->toBeNull()->and($page->visa_at)->not->toBeNull()
        ->and($page->month->format('Y-m'))->toBe('2026-09')
        ->and(FollowUpEvaluation::query()->count())->toBe(1);
    Storage::disk(TenantStorage::DISK)->assertMissing($this->path);
});

it('leaves the pages of other people alone', function () {
    $other = Person::query()->create(['first_name' => 'Paul', 'last_name' => 'Martin']);
    $page = FollowUpPage::query()->create(['dossier_id' => $this->dossier->id, 'person_id' => $other->id, 'part' => FollowUpPage::CENTRE, 'month' => '2026-09-01', 'observations' => ['w1' => 'Autre']]);

    BookletAnonymisation::scrub([$this->person->id]);

    expect($page->fresh()->observations)->toBe(['w1' => 'Autre']);
});

it('exports the pages in the sessions export', function () {
    $export = PersonSessionsExport::for($this->person->id)['livrets'];

    expect($export)->toHaveCount(1)
        ->and($export[0]['mois'])->toBe('2026-09')->and($export[0]['partie'])->toBe('centre')
        ->and($export[0]['travaux_stagiaire']['w1'])->toBe('Accueil de la clientèle')
        ->and($export[0]['observations']['w1'])->toBe('Très bon mois')
        ->and($export[0]['nom_signature_stagiaire'])->toBe('Léa Durand')->and($export[0]['signe_par_stagiaire_le'])->not->toBeNull()
        ->and($export[0])->not->toHaveKeys(['trainee_ip', 'ip', 'trainee_agent'])
        ->and($export[0]['vise_le'])->not->toBeNull();
});

it('scrubs the pages when the person is anonymised through the CRM', function () {
    app(Anonymiser::class)->anonymise($this->person, 'manual');

    expect($this->page->fresh()->entries)->toBeNull()->and($this->page->fresh()->trainee_signer_name)->toBeNull();
    Storage::disk(TenantStorage::DISK)->assertMissing($this->path);
});

it('sees the booklet as linked data of a person', function () {
    expect(FicheReferences::linked('person', $this->person->id))->toBeTrue();
});

it('moves the pages and marks to the kept person on a merge, without collision', function () {
    $keep = Person::query()->create(['first_name' => 'Léa', 'last_name' => 'Durand-Martin']);
    FollowUpEvaluation::query()->create(['dossier_id' => $this->dossier->id, 'person_id' => $this->person->id, 'skill_key' => str_repeat('a', 64), 'side' => 'centre', 'level' => 'A']);

    FicheReferences::merge('person', $keep->id, $this->person->id);

    expect(FollowUpPage::query()->where('person_id', $keep->id)->count())->toBe(1)
        ->and(FollowUpPage::query()->where('person_id', $this->person->id)->count())->toBe(0)
        ->and(FollowUpEvaluation::query()->where('person_id', $keep->id)->count())->toBe(1);
});

it('merges colliding pages without losing a week, a visa or a signature, and marks keep the kept person', function () {
    $keep = Person::query()->create(['first_name' => 'Léa', 'last_name' => 'Durand-Martin']);
    $other = FollowUpPage::query()->create([
        'dossier_id' => $this->dossier->id, 'person_id' => $keep->id, 'part' => FollowUpPage::CENTRE, 'month' => '2026-09-01',
        'entries' => ['w2' => 'Semaine deux'], 'trainee_paper' => true,
    ]);
    $key = str_repeat('b', 64);
    foreach ([[$keep->id, 'ECA'], [$this->person->id, 'A']] as [$who, $level]) {
        FollowUpEvaluation::query()->create(['dossier_id' => $this->dossier->id, 'person_id' => $who, 'skill_key' => $key, 'side' => 'centre', 'level' => $level]);
    }

    FicheReferences::merge('person', $keep->id, $this->person->id);

    $page = FollowUpPage::query()->where('person_id', $keep->id)->sole();
    expect($page->id)->toBe($other->id)
        ->and($page->entries)->toEqual(['w2' => 'Semaine deux', 'w1' => 'Accueil de la clientèle'])
        ->and($page->observations['w1'])->toBe('Très bon mois')
        ->and($page->visa_at)->not->toBeNull()
        ->and($page->trainee_signed_at)->not->toBeNull()->and($page->trainee_signature_path)->toBe($this->path)
        ->and(FollowUpPage::query()->where('person_id', $this->person->id)->count())->toBe(0)
        ->and(FollowUpEvaluation::query()->where('person_id', $keep->id)->sole()->level)->toBe('ECA')
        ->and(FollowUpEvaluation::query()->where('person_id', $this->person->id)->count())->toBe(0);
    Storage::disk(TenantStorage::DISK)->assertExists($this->path);
});

it('renders the PDF for a month with séances and nothing typed yet', function () {
    $this->page->delete();

    $this->actingAs(admin(true))->get("/livrets/{$this->dossier->id}/{$this->person->id}/centre.pdf")->assertOk();
});

it('lays the booklet of a trainee out by his template: cover, texts in their order, annexes, hidden parts', function () {
    $this->actingAs($by = admin(true));
    $url = "/livrets/{$this->dossier->id}/{$this->person->id}/centre.pdf";
    // The default template adds the cover only.
    $this->get($url)->assertOk();
    expect(implode('', $this->html))->toContain('class="cover"')->toContain('Livret de suivi')->toContain('Très bon mois')->not->toContain('Équipe pédagogique');

    $templates = app(BookletTemplates::class);
    $text = fn (string $title, string $body, bool $on = true) => ['type' => 'text', 'title' => $title, 'enabled' => $on, 'body' => $body, 'signers' => []];
    $template = $templates->save(null, ['kind' => 'centre', 'name' => 'FLE', 'cover_title' => 'Mon livret FLE', 'director_note' => 'Bienvenue',
        'team' => [['role' => 'Référent handicap', 'name' => 'Anne Petit', 'phone' => null, 'email' => null]], 'training_ids' => [], 'das_ids' => [l2Training()->das_id],
        'parts' => [$text('Accueil', 'Bonjour {stagiaire}, du {debut} au {fin}.'), ...array_slice(TemplateParts::defaults(BookletKind::Centre), 0, 2), $text('Caché', 'Invisible', false), $text('Après', '<b>Fin</b>')]], $by);
    $templates->addPdf($template, 'Règlement', UploadedFile::fake()->createWithContent('r.pdf', "%PDF-1.4\n%%EOF"));
    $this->html = [];
    $this->get($url)->assertOk();
    $html = implode('', $this->html);

    expect($html)->toContain('Mon livret FLE')->toContain('Bienvenue')->toContain('Anne Petit')->toContain('Bonjour Léa DURAND, du 01/09/2026 au 30/09/2026.')
        ->toContain('&lt;b&gt;Fin')->not->toContain('Invisible')->not->toContain('Saluer')
        ->and(strpos($html, 'Bonjour Léa'))->toBeLessThan(strpos($html, 'Anne Petit'))
        ->and(strpos($html, 'Très bon mois'))->toBeLessThan(strpos($html, 'Fin'));
    $this->get(route('sessions.booklet-templates.preview', $template->id))->assertOk();
    expect(end($this->html))->toContain('Camille EXEMPLE');
});

it('keeps the centre PDF of an apprentice without cover nor template', function () {
    Paperwork::registerAlternance(fn () => ['apprentice_person_id' => $this->person->id, 'training_id' => null]);
    $this->actingAs(admin(true))->get("/livrets/{$this->dossier->id}/{$this->person->id}/centre.pdf")->assertOk();

    expect(implode('', $this->html))->not->toContain('class="cover"')->toContain('Partie centre de formation')->toContain('Grille de compétences - centre');
});
