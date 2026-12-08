<?php

use App\Modules\Admissions\Booklet\BookletController;
use App\Modules\Core\Companies\Company;
use App\Modules\Crm\People\Person;
use App\Modules\Sessions\Booklets\CompanyPages;
use App\Modules\Sessions\Booklets\FollowUpLink;
use App\Modules\Sessions\Booklets\FollowUpVisit;
use App\Modules\Sessions\Booklets\SendFollowUpLink;
use App\Modules\Sessions\Enrolments\Enrolment;
use App\Modules\Sessions\Permissions;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/Support/admissions.php';
require_once __DIR__.'/Support/booklet.php';

beforeEach(function () {
    adSetUp();
    Company::factory()->default()->create();
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-02-15 10:00', 'Europe/Paris'));
    $this->c = bookletApprentice();
    Person::query()->whereKey($this->c->person_id)->update(['email' => 'lea.durand@example.test']);
    $this->url = "/livrets/{$this->c->dossier_id}/{$this->c->person_id}";
});

afterEach(fn () => CarbonImmutable::setTestNow());

function cbsSuivi(Enrolment $e): string
{
    return "/sessions/{$e->training_session_id}/stagiaires/{$e->id}/suivi";
}

it('shows the company months of the apprentice in the « Entreprise » sub-tab, without drawings', function () {
    $c = $this->c;
    CompanyPages::page((string) $c->dossier_id, $c->person_id, '2027-01')->forceFill([
        'entries' => ['w1' => 'Mise en place'], 'observations' => ['w1' => 'Très investie'],
        'trainee_signed_at' => now(), 'trainee_signature_path' => 'tenants/x/booklet_signatures/a.png', 'trainee_signer_name' => 'Léa DURAND',
    ])->save();

    $this->actingAs(bookletTrainerUser('Cauret'))->get($this->url.'?partie=entreprise')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('sessions/booklets/show')
            ->where('tabs', ['centre', 'entreprise', 'visites', 'grille'])
            ->where('tab', 'entreprise')
            ->where('company.editable', true)
            ->where('company.header.tutor', 'Paul Martin')
            ->where('company.header.tutor_email', true)
            ->where('company.header.apprentice_email', true)
            ->where('company.header.employer', 'Hôtel du Parc')
            ->where('company.pdf_url', "{$this->url}/apprentissage.pdf")
            ->has('company.months', 2)
            ->where('company.months.0.month', '2027-02')
            ->where('company.months.1.page.entries.w1', 'Mise en place')
            ->where('company.months.1.page.observations.w1', 'Très investie')
            ->where('company.months.1.page.trainee', ['status' => 'signed', 'at' => '15/02/2027 à 10:00', 'name' => 'Léa DURAND'])
            ->where('company.months.1.to_visa', true)
            ->where('company.months.1.in_contract', true)
            ->missing('company.months.1.centre'));

    // The « Livret » tab of the trainee's « Suivi » page, same data.
    $lea = Enrolment::query()->where('dossier_id', $c->dossier_id)->where('person_id', $c->person_id)->firstOrFail();
    $this->actingAs(admin(true))->get(cbsSuivi($lea).'?onglet=livret&partie=entreprise')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('booklet.tab', 'entreprise')->has('booklet.company.months', 2));
});

it('sends the links, notes « signé sur papier », visas and keeps the tutor\'s observations from the screen', function () {
    $c = $this->c;
    $trainer = bookletTrainerUser('Cauret');
    $from = $this->url.'?partie=entreprise';
    Queue::fake();

    $this->actingAs($trainer)->from($from)->post("{$this->url}/mois/2027-01/entreprise/envoyer/trainee")->assertRedirect($from)
        ->assertSessionHas('success', 'Lien envoyé à lea.durand@example.test.');
    Queue::assertPushed(SendFollowUpLink::class);
    $this->actingAs($trainer)->post("{$this->url}/mois/2027-01/entreprise/papier/tutor")->assertRedirect();
    $this->actingAs($trainer)->put("{$this->url}/mois/2027-01/entreprise/observations", ['observations' => ['w2' => 'Dit par téléphone']])
        ->assertStatus(409); // the tutor signed (on paper): nothing changes any more
    $this->actingAs($trainer)->put("{$this->url}/mois/2027-02/entreprise/observations", ['observations' => ['w1' => 'Dit par téléphone']])->assertRedirect();
    $this->actingAs($trainer)->post("{$this->url}/mois/2027-01/entreprise/visa")->assertRedirect();
    $this->actingAs($trainer)->post("{$this->url}/mois/2027-04/entreprise/envoyer/trainee")->assertSessionHasErrors('month');

    $this->actingAs($trainer)->get($from)->assertInertia(fn (Assert $page) => $page
        ->where('company.months.1.page.trainee.status', 'sent')
        ->where('company.months.1.links.trainee.email', 'lea.durand@example.test')
        ->where('company.months.1.page.tutor.status', 'paper')
        ->where('company.months.1.to_visa', false)
        ->where('company.months.0.page.observations.w1', 'Dit par téléphone'));
    $this->actingAs($trainer)->delete("{$this->url}/mois/2027-01/entreprise/visa")->assertRedirect();
    expect(CompanyPages::page((string) $c->dossier_id, $c->person_id, '2027-01')->fresh()->visa_at)->toBeNull()
        ->and(FollowUpLink::query()->count())->toBe(1)
        ->and(DB::table('booklet_links')->count())->toBe(0)
        ->and(DB::table('booklet_months')->count())->toBe(0);
});

it('lets whoever follows the booklet add, change and delete the visits', function () {
    $c = $this->c;
    $trainer = bookletTrainerUser('Cauret');

    $this->actingAs($trainer)->post("{$this->url}/visites", ['visited_on' => '2027-02-10', 'points' => 'Points abordés : hygiène'])
        ->assertRedirect()->assertSessionHas('success', 'Visite enregistrée.');
    $this->actingAs($trainer)->post("{$this->url}/visites", ['visited_on' => '2027-02-16', 'points' => ''])
        ->assertSessionHasErrors(['visited_on' => 'La date ne peut pas être dans le futur.', 'points' => 'Indiquez les points abordés.']);
    $visit = FollowUpVisit::query()->sole();
    expect($visit->trainer_user_id)->toBe($trainer->id)->and($visit->dossier_id)->toBe($c->dossier_id);

    $this->actingAs($trainer)->put("{$this->url}/visites/{$visit->id}", ['visited_on' => '2027-02-11', 'points' => 'sécurité'])->assertSessionHasNoErrors();
    $this->actingAs($trainer)->get($this->url.'?partie=visites')->assertInertia(fn (Assert $page) => $page
        ->where('tab', 'visites')->has('visits', 1)->where('visits.0.visited_on', '2027-02-11')->where('visits.0.points', 'sécurité'));
    $this->actingAs($trainer)->delete("{$this->url}/visites/{$visit->id}")->assertRedirect();
    expect(FollowUpVisit::query()->count())->toBe(0)->and(FollowUpVisit::withTrashed()->count())->toBe(1)
        ->and(DB::table('booklet_visits')->count())->toBe(0);
});

it('shows the company column of the grid read only, and refuses the booklet out of the trainer\'s séances', function () {
    $this->actingAs(bookletTrainerUser('Cauret'))->get($this->url.'?partie=grille')->assertInertia(fn (Assert $page) => $page
        ->where('tab', 'grille')->has('grid.types.0.competences.0.skills.0.company')->has('grid.types.0.competences.0.skills.0.centre'));

    $other = bookletTrainerUser('Autre');
    $this->actingAs($other)->get($this->url)->assertNotFound();
    $this->actingAs($other)->post("{$this->url}/mois/2027-01/entreprise/papier/trainee")->assertNotFound();
    $this->actingAs($other)->post("{$this->url}/visites", ['visited_on' => '2027-02-10', 'points' => 'x'])->assertNotFound();
    $this->actingAs($other)->get("{$this->url}/apprentissage.pdf")->assertNotFound();
});

it('lists the apprentices by the « entreprise » part', function () {
    $this->actingAs(bookletTrainerUser('Cauret'))->get('/livrets?partie=entreprise')->assertInertia(fn (Assert $page) => $page
        ->component('sessions/booklets/index')->where('part', 'company')->has('rows', 1)
        ->where('rows.0.person_id', $this->c->person_id)->where('rows.0.parts.company', true));
    $this->actingAs(bookletTrainerUser('Cauret'))->get('/livrets?partie=stage')->assertInertia(fn (Assert $page) => $page->has('rows', 0));
});

it('redirects the former addresses of the apprenticeship booklet, the same 404 out of the scope', function () {
    $c = $this->c;
    $trainer = bookletTrainerUser('Cauret');

    $this->actingAs($trainer)->get('/admissions/livret')->assertStatus(301)->assertRedirect('/livrets?partie=entreprise');
    $this->actingAs($trainer)->get("/admissions/livret/{$c->id}")->assertStatus(301)->assertRedirect($this->url.'?partie=entreprise');
    $this->actingAs($trainer)->get("/admissions/livret/{$c->id}/livret.pdf")->assertStatus(301)->assertRedirect($this->url.'/apprentissage.pdf');
    $this->actingAs(bookletTrainerUser('Autre'))->get("/admissions/livret/{$c->id}")->assertNotFound();
    $this->actingAs($trainer)->get('/admissions/livret/'.Str::uuid())->assertNotFound();
    // The former actions are gone.
    $this->actingAs($trainer)->post("/admissions/livret/{$c->id}/mois/2027-01/papier/apprentice")->assertNotFound();
});

it('links the candidature to the « Entreprise » part, or says the booklet waits for the dossier', function () {
    $c = $this->c;
    $this->actingAs(admin(true))->get("/admissions/candidatures/{$c->id}")->assertInertia(fn (Assert $page) => $page
        ->where('booklet_url', $this->url.'?partie=entreprise')->where('can.booklet', true));
    $this->actingAs(userWithPermissions(['admissions.candidatures.view', Permissions::SESSIONS_VIEW]))->get("/admissions/candidatures/{$c->id}")
        ->assertInertia(fn (Assert $page) => $page->where('booklet_url', null));

    $without = adCandidature();
    $this->actingAs(admin(true))->get("/admissions/candidatures/{$without->id}")->assertInertia(fn (Assert $page) => $page->where('booklet_url', null));
    $this->actingAs(admin(true))->get("/admissions/candidatures/{$without->id}/livret.pdf")->assertStatus(409)
        ->assertSee(BookletController::NO_DOSSIER);
});
