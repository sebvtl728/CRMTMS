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

it('sums up the booklet on the follow-up page with a link to it', function () {
    $lea = ftEnrolment();

    $this->actingAs(admin(true))->get(ftUrl($lea))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('sessions/sessions/enrolment-follow-up')
        ->where('booklet.url', "/livrets/{$lea->dossier_id}/{$lea->person_id}")
        ->where('booklet.parts', ['centre' => true, 'company' => false, 'placement' => false])
        ->where('booklet.pending', 1)
        ->has('booklet.months', 2)
        ->where('booklet.months.0.month', '2026-10')
        ->where('booklet.months.0.visaed', false)
        ->where('booklet.apprenticeship_url', null));
});

it('counts a visaed month and links the apprenticeship booklet of an apprentice', function () {
    $lea = ftEnrolment();
    FollowUpBooklets::registerApprenticeshipLink(fn (string $dossierId, string $personId) => '/admissions/livret/x');
    $this->actingAs($admin = admin(true));
    FollowUpBooklets::centreVisa($lea->dossier_id, $lea->person_id, '2026-09', $admin);

    $this->get(ftUrl($lea))->assertInertia(fn (Assert $page) => $page
        ->where('booklet.pending', 0)
        ->where('booklet.months.1.visaed', true)
        ->where('booklet.apprenticeship_url', '/admissions/livret/x'));
});

it('has no booklet without the right, nor for a training without booklet', function () {
    $lea = ftEnrolment();
    $this->actingAs(userWithPermissions([Permissions::SESSIONS_VIEW]))->get(ftUrl($lea))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('booklet', null));

    $paul = ftEnrolment(false);
    $this->actingAs(admin(true))->get(ftUrl($paul))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('booklet', null));
});
