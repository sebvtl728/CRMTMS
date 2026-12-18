<?php

use App\Modules\Admissions\InfoMeetings\InfoMeetingDas;
use App\Modules\Admissions\InfoMeetings\InfoMeetingInvitations;
use App\Modules\Admissions\InfoMeetings\InfoMeetingLink;
use App\Modules\Admissions\InfoMeetings\InfoMeetingRegistrations;
use App\Modules\Admissions\Permissions;
use App\Modules\Core\Access\AccessScope;
use App\Modules\Core\Access\Scopes;
use App\Modules\Core\References\ReferenceItem;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Core\Users\User;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/../Support/admissions.php';
require_once __DIR__.'/../Support/info-meetings.php';

beforeEach(function () {
    adSetUp();
    $this->travelTo(CarbonImmutable::parse('2026-12-18 09:00', 'Europe/Paris'));
});

function hdHotel(): ReferenceItem
{
    return crmItem(ReferenceList::Das, 'Hôtellerie-restauration');
}

function hdSwitchOff(ReferenceItem $das): void
{
    InfoMeetingDas::set($das, false, admin(twoFactor: true));
}

/** A user who sees and organises the information meetings of « Hôtellerie-restauration » only. */
function hdHotelUser(): User
{
    $user = adUser([Permissions::INFO_MEETINGS_VIEW => AccessScope::Das, Permissions::INFO_MEETINGS_MANAGE => AccessScope::Das]);
    followDas($user, hdHotel());

    return $user;
}

it('hides the meetings of a DAS switched off, even from the administrator', function () {
    $meeting = imMeeting([adTraining()]);
    hdSwitchOff(hdHotel());
    $this->actingAs(admin(twoFactor: true));

    $this->get('/admissions/infos-collectives')->assertInertia(fn (Assert $p) => $p->has('meetings.data', 0));
    $this->get("/admissions/infos-collectives/{$meeting->id}")->assertNotFound();
});

it('brings everything back when the DAS is switched on again', function () {
    $meeting = imMeeting([adTraining()]);
    hdSwitchOff(hdHotel());
    InfoMeetingDas::set(hdHotel(), true, admin(twoFactor: true));
    $this->actingAs(admin(twoFactor: true));

    $this->get("/admissions/infos-collectives/{$meeting->id}")->assertOk();
});

it('closes the public link and the personal links of a DAS switched off', function () {
    $meeting = imMeeting([adTraining()]);
    $c = adCandidature(['info_meeting_id' => $meeting->id]);
    $this->actingAs(admin(twoFactor: true));
    $token = app(InfoMeetingLink::class)->open($meeting, admin(twoFactor: true));
    $personal = substr((string) $this->getJson("/admissions/infos-collectives/{$meeting->id}/registrations/{$c->id}/invitation")->assertOk()->json('url'), -40);
    expect(InfoMeetingLink::findByToken($token))->not->toBeNull()
        ->and(InfoMeetingInvitations::findByToken($personal))->not->toBeNull();

    hdSwitchOff(hdHotel());

    expect(InfoMeetingLink::findByToken($token))->toBeNull()
        ->and(InfoMeetingInvitations::findByToken($personal))->toBeNull();
});

it('hides the menu entry and the Candidats button from whoever has no DAS switched on', function () {
    $user = hdHotelUser();
    $this->actingAs($user);
    $this->get('/admissions/infos-collectives')->assertInertia(fn (Assert $p) => $p->where('info_meetings_menu', true));

    hdSwitchOff(hdHotel());

    $this->get('/aide')->assertInertia(fn (Assert $p) => $p->where('info_meetings_menu', false));
    $this->get('/admissions/infos-collectives')->assertForbidden();
});

it('keeps the menu for whoever may switch a DAS back on', function () {
    hdSwitchOff(hdHotel());
    $user = adUser([Permissions::INFO_MEETINGS_VIEW => AccessScope::Das, Permissions::INFO_MEETINGS_ACTIVATE => AccessScope::Das]);
    followDas($user, hdHotel());
    $this->actingAs($user);

    $this->get('/admissions/infos-collectives')->assertOk()->assertInertia(fn (Assert $p) => $p
        ->where('info_meetings_menu', true)
        ->where('das_switches', [['id' => hdHotel()->id, 'label' => 'Hôtellerie-restauration', 'enabled' => false]]));
});

it('hides the menu from an organisme-wide user once every DAS is off', function () {
    $user = adUser([Permissions::INFO_MEETINGS_VIEW => null]);
    foreach (ReferenceItem::query()->where('list', ReferenceList::Das)->get() as $das) {
        hdSwitchOff($das);
    }
    $this->actingAs($user);

    $this->get('/aide')->assertInertia(fn (Assert $p) => $p->where('info_meetings_menu', false));
});

it('offers no meeting of a DAS switched off on a new candidature', function () {
    imMeeting([adTraining()]);
    hdSwitchOff(hdHotel());
    $this->actingAs(admin(twoFactor: true));

    expect(InfoMeetingRegistrations::offered(admin(twoFactor: true)))->toBe([]);
});

it('offers only « Ses DAS » and « Tout l\'organisme » for the activate right', function () {
    expect(App\Modules\Core\Access\Permissions::scopesFor(Permissions::INFO_MEETINGS_ACTIVATE))->toBe([AccessScope::Das, AccessScope::All])
        ->and(App\Modules\Core\Access\Permissions::scopesFor(Permissions::INFO_MEETINGS_VIEW))->toContain(AccessScope::Own);
});

it('shows no switches to whoever follows no DAS', function () {
    $user = adUser([Permissions::INFO_MEETINGS_VIEW => AccessScope::Das, Permissions::INFO_MEETINGS_ACTIVATE => AccessScope::Das]);

    expect(InfoMeetingDas::switches($user))->toBeNull();
});

it('reads a « Ses fiches » saved on the activate right as « Ses DAS »', function () {
    $user = adUser([Permissions::INFO_MEETINGS_VIEW => AccessScope::Das, Permissions::INFO_MEETINGS_ACTIVATE => AccessScope::Own]);
    followDas($user, hdHotel());

    expect(Scopes::of($user, Permissions::INFO_MEETINGS_ACTIVATE))->toBe(AccessScope::Das)
        ->and(collect(InfoMeetingDas::switches($user))->pluck('id')->all())->toBe([hdHotel()->id]);
});
