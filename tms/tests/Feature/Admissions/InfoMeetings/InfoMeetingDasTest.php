<?php

use App\Modules\Admissions\InfoMeetings\InfoMeeting;
use App\Modules\Admissions\InfoMeetings\InfoMeetingDas;
use App\Modules\Admissions\Permissions;
use App\Modules\Core\Access\AccessScope;
use App\Modules\Core\Access\Role;
use App\Modules\Core\Audit\AuditLog;
use App\Modules\Core\References\ReferenceItem;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Core\Tenancy\Tenant;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/../Support/admissions.php';
require_once __DIR__.'/../Support/info-meetings.php';

beforeEach(function () {
    adSetUp();
    $this->travelTo(CarbonImmutable::parse('2026-12-10 09:00', 'Europe/Paris'));
});

function imdHotel(): ReferenceItem
{
    return crmItem(ReferenceList::Das, 'Hôtellerie-restauration');
}

function imdSupports(): ReferenceItem
{
    return crmItem(ReferenceList::Das, 'Métiers supports');
}

/** @return array<string, mixed> */
function imdPayload(): array
{
    return [
        'title' => 'Info collective Hôtellerie',
        'starts_at' => '2026-12-15 14:00',
        'ends_at' => '2026-12-15 16:00',
        'location' => 'Salle 2',
        'das_id' => imdHotel()->id,
        'training_ids' => [adTraining()->id],
    ];
}

it('keeps every DAS on until someone switches one off', function () {
    expect(InfoMeetingDas::enabled(imdHotel()->id))->toBeTrue()
        ->and(InfoMeetingDas::enabled(imdSupports()->id))->toBeTrue();
});

it('refuses a new meeting in a DAS switched off, and hides that DAS from the form', function () {
    $this->actingAs(admin(twoFactor: true));
    $this->post('/admissions/infos-collectives/das/'.imdHotel()->id, ['enabled' => false])->assertRedirect();

    $this->post('/admissions/infos-collectives', imdPayload())
        ->assertSessionHasErrors(['das_id' => 'Les infos collectives ne sont pas activées pour ce DAS.']);
    expect(InfoMeeting::query()->count())->toBe(0);

    $this->get('/admissions/infos-collectives/create')->assertInertia(fn (Assert $p) => $p
        ->where('options.das', fn ($das) => ! collect($das)->pluck('value')->contains(imdHotel()->id)
            && collect($das)->pluck('value')->contains(imdSupports()->id)));
});

it('keeps an existing meeting of a DAS switched off usable', function () {
    $this->actingAs(admin(twoFactor: true));
    $this->post('/admissions/infos-collectives', imdPayload())->assertSessionHasNoErrors();
    $meeting = InfoMeeting::query()->sole();
    $this->post('/admissions/infos-collectives/das/'.imdHotel()->id, ['enabled' => false]);

    $this->put("/admissions/infos-collectives/{$meeting->id}", [...imdPayload(), 'location' => 'Salle 3'])->assertSessionHasNoErrors();
    expect($meeting->fresh()->location)->toBe('Salle 3');
    $this->get("/admissions/infos-collectives/{$meeting->id}/edit")->assertInertia(fn (Assert $p) => $p
        ->where('options.das', fn ($das) => collect($das)->pluck('value')->contains(imdHotel()->id)));
});

it('lets a DAS responsible switch on and off only the DAS he follows, journaled', function () {
    $user = adUser([Permissions::INFO_MEETINGS_VIEW => AccessScope::Das, Permissions::INFO_MEETINGS_ACTIVATE => AccessScope::Das]);
    followDas($user, imdHotel());
    $this->actingAs($user);

    $this->post('/admissions/infos-collectives/das/'.imdSupports()->id, ['enabled' => false])->assertForbidden();
    $this->post('/admissions/infos-collectives/das/'.imdHotel()->id, ['enabled' => false])
        ->assertRedirect()->assertSessionHas('status', 'Infos collectives désactivées pour le DAS Hôtellerie-restauration.');
    expect(InfoMeetingDas::enabled(imdHotel()->id))->toBeFalse()
        ->and(InfoMeetingDas::enabled(imdSupports()->id))->toBeTrue()
        ->and(AuditLog::query()->where('event', 'info_meetings.das_disabled')->count())->toBe(1);

    $this->post('/admissions/infos-collectives/das/'.imdHotel()->id, ['enabled' => true])
        ->assertSessionHas('status', 'Infos collectives activées pour le DAS Hôtellerie-restauration.');
    expect(InfoMeetingDas::enabled(imdHotel()->id))->toBeTrue();

    // The switches of the page: his DAS only.
    $this->get('/admissions/infos-collectives')->assertInertia(fn (Assert $p) => $p
        ->where('das_switches', [['id' => imdHotel()->id, 'label' => 'Hôtellerie-restauration', 'enabled' => true]]));
});

it('shows no switch and refuses the change without the right', function () {
    $this->actingAs(adUser([Permissions::INFO_MEETINGS_VIEW => null, Permissions::INFO_MEETINGS_MANAGE => null]));

    $this->get('/admissions/infos-collectives')->assertInertia(fn (Assert $p) => $p->where('das_switches', null));
    $this->post('/admissions/infos-collectives/das/'.imdHotel()->id, ['enabled' => false])->assertForbidden();
});

it('starts a DAS created after the switches were set switched off', function () {
    $this->actingAs(admin(twoFactor: true));
    $this->post('/admissions/infos-collectives/das/'.imdSupports()->id, ['enabled' => false]);
    $new = ReferenceItem::query()->create(['list' => ReferenceList::Das->value, 'code' => 'mobilite', 'label' => 'Mobilité', 'position' => 99, 'is_active' => true]);

    expect(InfoMeetingDas::enabled($new->id))->toBeFalse()
        ->and(InfoMeetingDas::enabled(imdHotel()->id))->toBeTrue();
});

it('gives the right to the DAS responsible on his DAS, to the administrator and the direction', function () {
    expect(Permissions::defaultsFor(Role::ResponsableDas))->toContain(Permissions::INFO_MEETINGS_ACTIVATE)
        ->and(Permissions::defaultScopesFor(Role::ResponsableDas)[Permissions::INFO_MEETINGS_ACTIVATE])->toBe(AccessScope::Das)
        ->and(Permissions::defaultsFor(Role::Direction))->toContain(Permissions::INFO_MEETINGS_ACTIVATE)
        ->and(Permissions::requires()[Permissions::INFO_MEETINGS_ACTIVATE])->toBe(Permissions::INFO_MEETINGS_VIEW);
});

it('switches on every existing DAS of the organisme at the update', function () {
    $migration = require database_path('migrations/2027_02_25_000001_info_meeting_das_switches.php');
    $migration->up();

    $ids = data_get(Tenant::query()->whereKey(tenant()->id)->sole()->settings, 'admissions.info_meeting_das');
    expect($ids)->toContain(imdHotel()->id, imdSupports()->id);
    $new = ReferenceItem::query()->create(['list' => ReferenceList::Das->value, 'code' => 'mobilite', 'label' => 'Mobilité', 'position' => 99, 'is_active' => true]);
    expect(InfoMeetingDas::enabled($new->id))->toBeFalse();
});
