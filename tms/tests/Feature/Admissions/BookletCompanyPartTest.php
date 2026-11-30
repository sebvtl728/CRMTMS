<?php

use App\Modules\Admissions\Permissions as AdmissionsPermissions;
use App\Modules\Core\Companies\Company;
use App\Modules\Sessions\Enrolments\Enrolment;
use App\Modules\Sessions\Permissions;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/Support/admissions.php';
require_once __DIR__.'/Support/booklet.php';

beforeEach(function () {
    adSetUp();
    Company::factory()->default()->create();
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-02-15 10:00', 'Europe/Paris'));
});

afterEach(fn () => CarbonImmutable::setTestNow());

function bcSuivi(Enrolment $e): string
{
    return "/sessions/{$e->training_session_id}/stagiaires/{$e->id}/suivi";
}

it('shows the company months of the apprenticeship booklet in the « Livret » tab of the apprentice', function () {
    $c = bookletApprentice();
    $lea = Enrolment::query()->where('dossier_id', $c->dossier_id)->where('person_id', $c->person_id)->firstOrFail();

    $this->actingAs(admin(true))->get(bcSuivi($lea).'?onglet=livret&partie=entreprise')->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('booklet.tabs', ['centre', 'entreprise', 'grille'])
            ->where('booklet.tab', 'entreprise')
            ->where('booklet.company.candidature.id', $c->id)
            ->where('booklet.company.candidature.tutor', 'Paul Martin')
            ->where('booklet.company.candidature.tutor_email', 'paul.martin@example.test')
            ->where('booklet.company.pdf_url', "/admissions/livret/{$c->id}/livret.pdf")
            ->has('booklet.company.months', 2)
            ->where('booklet.company.months.0.month', '2027-02')
            ->where('booklet.company.months.0.places', ['company'])
            ->missing('booklet.company.months.0.pages.centre')
            ->missing('booklet.company.months.0.pages.company.apprentice.drawing')
            ->has('booklet.company.months.0.links.apprentice'));
});

it('leaves the company part to whoever follows the apprenticeship booklet', function () {
    $c = bookletApprentice();
    $lea = Enrolment::query()->where('dossier_id', $c->dossier_id)->where('person_id', $c->person_id)->firstOrFail();
    $viewer = userWithPermissions([Permissions::SESSIONS_VIEW, Permissions::BOOKLETS_MANAGE]);
    expect($viewer->can(AdmissionsPermissions::BOOKLET_MANAGE))->toBeFalse();

    $this->actingAs($viewer)->get(bcSuivi($lea).'?onglet=livret&partie=entreprise')->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('booklet.parts.company', true)
            ->where('booklet.company', null)
            ->where('booklet.tabs', ['centre', 'grille']));
});

it('brings a company action posted from the tab back to the same tab and sub-tab', function () {
    $c = bookletApprentice();
    $lea = Enrolment::query()->where('dossier_id', $c->dossier_id)->where('person_id', $c->person_id)->firstOrFail();
    $from = bcSuivi($lea).'?onglet=livret&partie=entreprise';

    $this->actingAs(admin(true))->from($from)
        ->post("/admissions/livret/{$c->id}/mois/2027-01/papier/apprentice")->assertRedirect($from);
    $this->get($from)->assertInertia(fn (Assert $page) => $page->where('booklet.company.months.1.pages.company.apprentice.status', 'paper'));
});
