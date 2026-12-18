<?php

use App\Modules\Admissions\Candidatures\Candidature;
use App\Modules\Admissions\InfoMeetings\InfoMeetingEntry;
use App\Modules\Core\Access\AccessScope;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Core\Todo\TodoSources;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/../Support/admissions.php';
require_once __DIR__.'/../Support/info-meetings.php';

beforeEach(function () {
    adSetUp();
    $this->travelTo(CarbonImmutable::parse('2026-12-10 09:00', 'Europe/Paris'));
});

/** @return array<string, mixed> */
function irtPerson(array $meetingTrainings): array
{
    return [
        'first_name' => 'Amina', 'last_name' => 'Diallo', 'birth_date' => '1995-02-01', 'mobile' => '0700000000',
        'email' => 'amina@example.test', 'postal_code' => '69002', 'city' => 'Lyon',
        'professional_situation_id' => irSituation()->id,
        'education_level_id' => crmItem(ReferenceList::EducationLevel, 'Niveau 4 (baccalauréat)')->id,
        'training_ids' => [$meetingTrainings[0]],
    ];
}

it('lets an assistant register without scanning', function () {
    $meeting = imMeeting();
    $user = adUser(['admissions.info_meetings.view' => null, 'admissions.info_meetings.manage' => null]);
    $this->actingAs($user);

    $this->post("/admissions/infos-collectives/{$meeting->id}/entries", irtPerson($meeting->trainingIds()))
        ->assertRedirect()->assertSessionHasNoErrors();
    expect(Candidature::query()->count())->toBe(1)
        ->and(InfoMeetingEntry::query()->sole()->status)->toBe(InfoMeetingEntry::VALIDATED);

    $this->postJson("/admissions/infos-collectives/{$meeting->id}/id-scan")->assertForbidden();
});

it('scans an identity card with admissions.id_scan on a reachable meeting only', function () {
    $meeting = imMeeting();
    $other = imMeeting(attributes: ['das_id' => crmItem(ReferenceList::Das, 'Métiers supports')->id]);
    $user = adUser(['admissions.info_meetings.view' => AccessScope::Das, 'admissions.id_scan' => null]);
    followDas($user, crmItem(ReferenceList::Das, 'Hôtellerie-restauration'));
    $this->actingAs($user);

    $this->postJson("/admissions/infos-collectives/{$meeting->id}/id-scan")->assertOk();
    $this->postJson("/admissions/infos-collectives/{$other->id}/id-scan")->assertNotFound();
});

it('validates received entries with the validate right only', function () {
    $meeting = imMeeting();
    $entry = irEntry($meeting);
    $this->actingAs(adUser(['admissions.info_meetings.view' => null, 'admissions.info_meetings.validate' => null]));

    $this->post("/admissions/infos-collectives/{$meeting->id}/entries/{$entry->id}/validate", ['person_id' => null])->assertRedirect();
    expect($entry->fresh()->status)->toBe(InfoMeetingEntry::VALIDATED)
        ->and(Candidature::query()->count())->toBeGreaterThan(0);
    $this->post("/admissions/infos-collectives/{$meeting->id}/entries", irtPerson($meeting->trainingIds()))->assertForbidden();
});

it('shows the info meetings without the candidatures', function () {
    $this->actingAs(adUser(['admissions.info_meetings.view' => null]));

    $this->get('/admissions/infos-collectives')->assertOk();
    $this->get('/admissions/candidatures')->assertForbidden();
});

it('applies the info meeting scope on the DAS of the meeting', function () {
    $meeting = imMeeting();
    $other = imMeeting(attributes: ['das_id' => crmItem(ReferenceList::Das, 'Métiers supports')->id]);
    $user = adUser(['admissions.info_meetings.view' => null, 'admissions.info_meetings.manage' => AccessScope::Das]);
    followDas($user, crmItem(ReferenceList::Das, 'Hôtellerie-restauration'));
    $this->actingAs($user);

    $this->get("/admissions/infos-collectives/{$meeting->id}/edit")->assertOk();
    $this->get("/admissions/infos-collectives/{$other->id}/edit")->assertForbidden();
});

it('sends the test to every present candidate with the positioning right', function () {
    $meeting = imMeeting();
    $this->actingAs(adUser(['admissions.info_meetings.view' => null, 'admissions.positioning.manage' => null]));
    $this->post("/admissions/infos-collectives/{$meeting->id}/follow-up/tests")->assertStatus(302);

    $this->actingAs(adUser(['admissions.info_meetings.view' => null, 'admissions.info_meetings.manage' => null]));
    $this->post("/admissions/infos-collectives/{$meeting->id}/follow-up/tests")->assertForbidden();
});

it('sends and grades a positioning test without candidatures.update', function () {
    foreach (['positioning.link', 'positioning.send', 'online.grade'] as $name) {
        expect(Route::getRoutes()->getByName("admissions.candidatures.{$name}")->gatherMiddleware())
            ->toContain('can:admissions.positioning.manage')->not->toContain('can:admissions.candidatures.update');
    }
    $candidature = adCandidature();
    $this->actingAs(adUser(['admissions.candidatures.view' => null, 'admissions.positioning.manage' => null]));
    $this->put("/admissions/candidatures/{$candidature->id}", ['notes' => 'x'])->assertForbidden();
    $this->get("/admissions/candidatures/{$candidature->id}")->assertInertia(fn (Assert $p) => $p->where('positioning.can_send', true));
});

it('gives the info meeting page one flag per right', function () {
    $meeting = imMeeting();
    $this->actingAs(adUser(['admissions.info_meetings.view' => null, 'admissions.info_meetings.manage' => null]));

    $this->get("/admissions/infos-collectives/{$meeting->id}")->assertInertia(fn (Assert $p) => $p
        ->where('can.manage', true)->where('can.validate', false)->where('can.id_scan', false)
        ->where('can.send_tests', false)->where('can.delete', false));
});

it('lists received entries in « À traiter » for the validate right', function () {
    irEntry(imMeeting());
    $keys = fn ($user) => array_column(TodoSources::for($user), 'key');

    expect($keys(adUser(['admissions.info_meetings.view' => null, 'admissions.info_meetings.validate' => null])))->toContain('admissions.info_meeting_entries')
        ->and($keys(adUser(['admissions.info_meetings.view' => null, 'admissions.info_meetings.manage' => null])))->not->toContain('admissions.info_meeting_entries');
});
