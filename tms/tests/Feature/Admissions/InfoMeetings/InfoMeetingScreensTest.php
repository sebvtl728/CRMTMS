<?php

use App\Modules\Admissions\InfoMeetings\InfoMeeting;
use App\Modules\Admissions\InfoMeetings\InfoMeetingEntry;
use App\Modules\Admissions\Permissions;
use App\Modules\Core\Access\AccessScope;
use App\Modules\Core\Audit\AuditLog;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Core\Users\User;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/../Support/admissions.php';
require_once __DIR__.'/../Support/info-meetings.php';

beforeEach(function () {
    adSetUp();
    $this->travelTo(CarbonImmutable::parse('2026-12-10 09:00', 'Europe/Paris'));
});

/** @return array<string, mixed> */
function imPayload(array $overrides = []): array
{
    return [
        'title' => 'Info collective Hôtellerie',
        'starts_at' => '2026-12-15 14:00',
        'ends_at' => '2026-12-15 16:00',
        'location' => 'Salle 2',
        'das_id' => crmItem(ReferenceList::Das, 'Hôtellerie-restauration')->id,
        'training_ids' => [adTraining()->id],
        ...$overrides,
    ];
}

/** A user whose candidature rights are limited to the DAS « Hôtellerie-restauration ». */
function imDasUser(): User
{
    $user = adUser([Permissions::INFO_MEETINGS_VIEW => AccessScope::Das, Permissions::INFO_MEETINGS_MANAGE => AccessScope::Das]);
    followDas($user, crmItem(ReferenceList::Das, 'Hôtellerie-restauration'));

    return $user;
}

it('creates a meeting, journaled, and shows it', function () {
    $this->actingAs(admin(twoFactor: true));

    $this->post('/admissions/infos-collectives', imPayload())->assertRedirect();

    $meeting = InfoMeeting::query()->sole();
    expect($meeting->trainingIds())->toBe([adTraining()->id])
        ->and($meeting->starts_at->setTimezone('Europe/Paris')->format('Y-m-d H:i'))->toBe('2026-12-15 14:00')
        ->and($meeting->responsible_user_id)->not->toBeNull()
        ->and(AuditLog::query()->where('auditable_type', 'info_meeting')->exists())->toBeTrue();

    $this->get("/admissions/infos-collectives/{$meeting->id}")->assertOk()
        ->assertInertia(fn (Assert $p) => $p->component('admissions/info-meetings/show')->where('meeting.title', 'Info collective Hôtellerie'));
    $this->get('/admissions/infos-collectives?when=upcoming')->assertOk()
        ->assertInertia(fn (Assert $p) => $p->component('admissions/info-meetings/index')->has('meetings.data', 1));
});

it('refuses a training of another DAS and an end before the start', function () {
    $this->actingAs(admin(twoFactor: true));
    $other = adTraining('BTS MCO', 'RNCP38362', 'Métiers supports');

    $this->post('/admissions/infos-collectives', imPayload(['training_ids' => [$other->id], 'ends_at' => '2026-12-15 13:00']))
        ->assertSessionHasErrors(['training_ids.0', 'ends_at']);
    expect(InfoMeeting::query()->count())->toBe(0);
});

it('proposes the origin of the latest meeting', function () {
    $this->actingAs(admin(twoFactor: true));
    $origin = crmItem(ReferenceList::ContactOrigin, 'Réseau');
    imMeeting(null, ['origin_id' => $origin->id]);

    $this->get('/admissions/infos-collectives/create')->assertOk()
        ->assertInertia(fn (Assert $p) => $p->component('admissions/info-meetings/form')->where('defaults.origin_id', $origin->id));
});

it('limits a DAS-scoped user to the meetings of his DAS', function () {
    $mine = imMeeting();
    $other = imMeeting([adTraining('BTS MCO', 'RNCP38362', 'Métiers supports')], ['das_id' => crmItem(ReferenceList::Das, 'Métiers supports')->id]);
    $this->actingAs(imDasUser());

    $this->get("/admissions/infos-collectives/{$mine->id}")->assertOk();
    $this->get("/admissions/infos-collectives/{$other->id}")->assertNotFound();
    $this->post('/admissions/infos-collectives', imPayload(['das_id' => crmItem(ReferenceList::Das, 'Métiers supports')->id, 'training_ids' => [adTraining('BTS MCO', 'RNCP38362', 'Métiers supports')->id]]))
        ->assertSessionHasErrors('das_id');
});

it('freezes the DAS once a record is validated and keeps the trainings ticked', function () {
    $this->actingAs(admin(twoFactor: true));
    $meeting = imMeeting();
    [$cuisine, $patisserie] = $meeting->trainingIds();
    $meeting->entries()->create(['status' => InfoMeetingEntry::PENDING, 'source' => InfoMeetingEntry::PUBLIC, 'data' => ['training_ids' => [$patisserie]], 'consent_at' => now(), 'submitted_at' => now()]);
    $validated = $meeting->entries()->create(['source' => InfoMeetingEntry::PUBLIC, 'data' => null, 'consent_at' => now(), 'submitted_at' => now()]);
    $validated->forceFill(['status' => InfoMeetingEntry::VALIDATED])->save();

    $this->put("/admissions/infos-collectives/{$meeting->id}", imPayload(['das_id' => crmItem(ReferenceList::Das, 'Métiers supports')->id, 'training_ids' => [$cuisine]]))
        ->assertSessionHasErrors(['das_id', 'training_ids']);

    $this->put("/admissions/infos-collectives/{$meeting->id}", imPayload(['title' => 'Nouvelle date', 'training_ids' => [$cuisine, $patisserie]]))
        ->assertSessionHasNoErrors();
    expect($meeting->fresh()->title)->toBe('Nouvelle date');
});

it('needs the delete right to put a meeting in the trash', function () {
    $meeting = imMeeting();
    $this->actingAs(adUser([Permissions::INFO_MEETINGS_VIEW => null, Permissions::INFO_MEETINGS_MANAGE => null]));
    $this->delete("/admissions/infos-collectives/{$meeting->id}")->assertForbidden();

    $this->actingAs(admin(twoFactor: true));
    $this->delete("/admissions/infos-collectives/{$meeting->id}")->assertRedirect('/admissions/infos-collectives');
    expect($meeting->fresh()->trashed())->toBeTrue();
});
