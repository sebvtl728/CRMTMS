<?php

use App\Modules\Crm\People\Person;
use App\Modules\Sessions\Enrolments\Enrolment;
use App\Modules\Sessions\Permissions;
use App\Modules\Sessions\Public\FollowUpBooklets;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/../Support/lot2a.php';
require_once __DIR__.'/../Support/planning.php';
require_once __DIR__.'/../Support/booklets.php';

beforeEach(function () {
    plSetUp();
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-10-15 10:00', 'Europe/Paris'));
});

afterEach(fn () => CarbonImmutable::setTestNow());

/** A trainee of a ticked training with séances in September and October. */
function ftEnrolment(bool $ticked = true): Enrolment
{
    $training = l2Training();
    $training->forceFill(['follow_up_booklet' => $ticked])->save();
    $dossier = l2Dossier(null, $training);
    $person = Person::query()->create(['first_name' => 'Léa', 'last_name' => 'Durand']);
    $session = plSession('2026-09-01', '2026-10-31');
    $module = plModule($session);
    plSeance($module, '2026-09-10', '09:00', '12:00');
    plSeance($module, '2026-10-05', '09:00', '12:00');

    return l2Enrol($dossier, $session, $person);
}

function ftUrl(Enrolment $enrolment): string
{
    return "/sessions/{$enrolment->training_session_id}/stagiaires/{$enrolment->id}/suivi";
}

it('shows the booklet itself in the « Livret » tab: centre months first', function () {
    $lea = ftEnrolment();

    $this->actingAs(admin(true))->get(ftUrl($lea))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('sessions/sessions/enrolment-follow-up')
        ->where('booklet.dossier_id', $lea->dossier_id)
        ->where('booklet.person_id', $lea->person_id)
        ->where('booklet.parts', ['centre' => true, 'company' => false, 'placement' => false])
        ->where('booklet.centre', ['shown' => true, 'editable' => true])
        ->where('booklet.tabs', ['centre', 'grille'])
        ->where('booklet.tab', 'centre')
        ->has('booklet.months', 2)
        ->where('booklet.months.0.month', '2026-10')
        ->where('booklet.months.0.to_visa', false)
        ->where('booklet.months.1.month', '2026-09')
        ->where('booklet.months.1.to_visa', true)
        ->has('booklet.months.0.learner.entries')
        ->where('booklet.grid', null)
        ->where('booklet.company', null)
        ->missing('booklet.url')
        ->missing('booklet.apprenticeship_url'));
});

it('opens the sub-tab of the URL, the grid included', function () {
    $lea = ftEnrolment();

    $this->actingAs(admin(true))->get(ftUrl($lea).'?onglet=livret&partie=grille')->assertInertia(fn (Assert $page) => $page
        ->where('booklet.tab', 'grille')
        ->where('booklet.months', [])
        ->has('booklet.grid.types'));
    $this->get(ftUrl($lea).'?onglet=livret&partie=entreprise')->assertInertia(fn (Assert $page) => $page->where('booklet.tab', 'centre'));
});

it('adds the company part of the apprentice only, from the registry of Admissions', function () {
    $lea = ftEnrolment();
    fbAlternance($lea->dossier()->firstOrFail(), $lea->person_id);
    $calls = [];
    FollowUpBooklets::registerCompanyPart(function (string $dossierId, string $personId) use (&$calls): ?array {
        $calls[] = $personId;

        return ['candidature' => ['id' => 'c-1'], 'months' => [], 'pdf_url' => '/admissions/livret/c-1/livret.pdf'];
    });
    $this->actingAs(admin(true));

    $this->get(ftUrl($lea).'?onglet=livret&partie=entreprise')->assertInertia(fn (Assert $page) => $page
        ->where('booklet.parts.company', true)
        ->where('booklet.tabs', ['centre', 'entreprise', 'grille'])
        ->where('booklet.tab', 'entreprise')
        ->where('booklet.months', [])
        ->where('booklet.company.candidature.id', 'c-1')
        ->where('booklet.company.pdf_url', '/admissions/livret/c-1/livret.pdf'));
    expect($calls)->toBe([$lea->person_id]);

    // Another trainee of the dossier is not the apprentice: no company part, the registry is not asked.
    $paul = l2Enrol($lea->dossier()->firstOrFail(), $lea->session()->firstOrFail(), Person::query()->create(['first_name' => 'Paul', 'last_name' => 'Petit']));
    $this->get(ftUrl($paul))->assertInertia(fn (Assert $page) => $page
        ->where('booklet.company', null)
        ->where('booklet.tabs', ['centre', 'grille']));
    expect($calls)->toBe([$lea->person_id]);
});

it('has no company sub-tab when Admissions does not let the viewer follow it', function () {
    $lea = ftEnrolment();
    fbAlternance($lea->dossier()->firstOrFail(), $lea->person_id);
    FollowUpBooklets::registerCompanyPart(fn (): ?array => null);

    $this->actingAs(admin(true))->get(ftUrl($lea).'?onglet=livret&partie=entreprise')->assertInertia(fn (Assert $page) => $page
        ->where('booklet.parts.company', true)
        ->where('booklet.company', null)
        ->where('booklet.tabs', ['centre', 'grille'])
        ->where('booklet.tab', 'centre'));
});

it('brings a visa posted from the tab back to the same tab and sub-tab', function () {
    $lea = ftEnrolment();
    $from = ftUrl($lea).'?onglet=livret&partie=centre';
    $this->actingAs(admin(true));

    $this->from($from)->post("/livrets/{$lea->dossier_id}/{$lea->person_id}/mois/2026-09/visa")->assertRedirect($from);
    $this->get($from)->assertInertia(fn (Assert $page) => $page->where('booklet.months.1.to_visa', false)->where('booklet.months.1.page.visa.by', fn ($by) => $by !== null));
});

it('has no booklet without the right, nor for a training without booklet', function () {
    $lea = ftEnrolment();
    $this->actingAs(userWithPermissions([Permissions::SESSIONS_VIEW]))->get(ftUrl($lea))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('booklet', null));

    $paul = ftEnrolment(false);
    $this->actingAs(admin(true))->get(ftUrl($paul))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('booklet', null));
});

it('announces the next month with séances when nothing is open yet', function () {
    $training = l2Training();
    $training->forceFill(['follow_up_booklet' => true])->save();
    $session = plSession('2026-12-01', '2027-01-31');
    $module = plModule($session);
    plSeance($module, '2026-12-07', '09:00', '12:00');
    plSeance($module, '2027-01-11', '09:00', '12:00');
    $lea = l2Enrol(l2Dossier(null, $training), $session, Person::query()->create(['first_name' => 'Léa', 'last_name' => 'Durand']));

    $this->actingAs(admin(true))->get(ftUrl($lea).'?onglet=livret')->assertInertia(fn (Assert $page) => $page
        ->where('booklet.months', [])
        ->where('booklet.upcoming', ['month' => '2026-12', 'label' => 'Décembre 2026', 'opens_on' => '01/12/2026', 'first_seance' => '07/12/2026']));
});

it('announces the next month after the open ones', function () {
    $lea = ftEnrolment();

    $this->actingAs(admin(true))->get(ftUrl($lea).'?onglet=livret')->assertInertia(fn (Assert $page) => $page
        ->has('booklet.months', 2)
        ->where('booklet.upcoming', null));
});
