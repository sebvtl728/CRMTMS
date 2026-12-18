<?php

use App\Modules\Admissions\Candidatures\Candidature;
use App\Modules\Admissions\InfoMeetings\InfoMeeting;
use App\Modules\Core\Access\AccessScope;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/../Support/admissions.php';
require_once __DIR__.'/../Support/info-meetings.php';

beforeEach(function () {
    adSetUp();
    $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00', 'Europe/Paris'));
});

/** A meeting on the Paris day $day, 14:00 to 16:00. */
function irMeeting(string $day, ?array $trainings = null, array $attributes = []): InfoMeeting
{
    $start = CarbonImmutable::parse($day.' 14:00', 'Europe/Paris');

    return imMeeting($trainings, ['starts_at' => $start, 'ends_at' => $start->addHours(2), ...$attributes]);
}

it('offers the planned or running meetings of the training on a new candidature', function () {
    $cuisine = adTraining();
    $past = irMeeting('2026-12-14', [$cuisine], ['title' => 'Passée']);
    $running = irMeeting('2026-12-15', [$cuisine], ['title' => 'Du jour']);
    $next = irMeeting('2026-12-20', [$cuisine, adTraining('CAP Pâtisserie', 'RNCP36005')], ['title' => 'À venir']);
    irMeeting('2026-12-22', [adTraining('CAP Pâtisserie', 'RNCP36005')], ['title' => 'Autre formation']);
    $trashed = irMeeting('2026-12-21', [$cuisine], ['title' => 'Corbeille']);
    $trashed->delete();
    $this->actingAs(admin(twoFactor: true));

    $this->get('/admissions/candidatures/create')->assertOk()->assertInertia(fn (Assert $p) => $p
        ->has('info_meetings', 3)
        ->where('info_meetings.0.id', $running->id)
        ->where('info_meetings.0.training_ids', [$cuisine->id])
        ->where('info_meetings.1.id', $next->id)
        ->where('info_meetings.0.label', fn (string $l) => str_contains($l, 'Du jour') && str_contains($l, '15/12/2026')));
    expect($past->id)->not->toBeNull();
});

it('registers the new candidature to the meeting chosen', function () {
    $meeting = irMeeting('2026-12-20', [adTraining()]);
    $person = adPerson();
    $this->actingAs(admin(twoFactor: true));

    $this->post('/admissions/candidatures', ['person_id' => $person->id, 'training_id' => adTraining()->id, 'info_meeting_id' => $meeting->id])->assertRedirect();

    $candidature = Candidature::query()->sole();
    expect($candidature->info_meeting_id)->toBe($meeting->id)->and($candidature->info_meeting_attendance)->toBeNull();
    $this->get("/admissions/candidatures/{$candidature->id}")->assertInertia(fn (Assert $p) => $p
        ->where('candidature.info_meeting.id', $meeting->id)
        ->where('candidature.info_meeting.day', '2026-12-20')
        ->where('candidature.info_meeting.attendance', null));
});

it('refuses a past meeting, one of another training, one in the trash and one out of scope', function () {
    $cuisine = adTraining();
    $past = irMeeting('2026-12-14', [$cuisine]);
    $other = irMeeting('2026-12-20', [adTraining('CAP Pâtisserie', 'RNCP36005')]);
    $trashed = irMeeting('2026-12-21', [$cuisine]);
    $trashed->delete();
    $this->actingAs(admin(twoFactor: true));

    foreach ([$past->id, $other->id, $trashed->id, (string) Str::uuid7(), 'x'] as $id) {
        $this->post('/admissions/candidatures', ['person_id' => adPerson()->id, 'training_id' => $cuisine->id, 'info_meeting_id' => $id])
            ->assertSessionHasErrors(['info_meeting_id' => 'Choisissez une info collective à venir ou en cours qui présente la formation visée.']);
    }
    expect(Candidature::query()->count())->toBe(0);

    $own = adUser(['admissions.candidatures.view' => AccessScope::Own, 'admissions.candidatures.update' => AccessScope::Own, 'crm.fiches.view' => null]);
    $foreign = irMeeting('2026-12-20', [$cuisine]);
    $this->actingAs($own)->post('/admissions/candidatures', ['person_id' => adPerson()->id, 'training_id' => $cuisine->id, 'info_meeting_id' => $foreign->id])
        ->assertSessionHasErrors('info_meeting_id');
});

it('lists the registered candidates on the meeting and marks their attendance from its day', function () {
    $meeting = irMeeting('2026-12-16', [adTraining()]);
    $lea = adCandidature(['info_meeting_id' => $meeting->id]);
    $tom = adCandidature(['person_id' => adPerson('Martin', ['first_name' => 'Tom'])->id, 'info_meeting_id' => $meeting->id]);
    $this->actingAs($admin = admin(twoFactor: true));

    $this->get("/admissions/infos-collectives/{$meeting->id}")->assertInertia(fn (Assert $p) => $p
        ->has('registrations', 2)
        ->where('registrations.0.candidature_id', $lea->id)
        ->where('registrations.0.name', 'Léa Durand')
        ->where('registrations.0.attendance', null)
        ->where('can_mark_attendance', false));
    $url = "/admissions/infos-collectives/{$meeting->id}/registrations/{$lea->id}";
    $this->put($url, ['attendance' => 'present'])->assertStatus(409);

    $this->travelTo(CarbonImmutable::parse('2026-12-16 15:00', 'Europe/Paris'));
    $this->flushSession();
    $this->actingAs($admin);
    $this->put($url, ['attendance' => 'present'])->assertRedirect()->assertSessionHasNoErrors();
    $this->put("/admissions/infos-collectives/{$meeting->id}/registrations/{$tom->id}", ['attendance' => 'absent'])->assertRedirect();
    $this->put($url, ['attendance' => 'maybe'])->assertSessionHasErrors('attendance');
    expect($lea->fresh()->info_meeting_attendance)->toBe('present')->and($tom->fresh()->info_meeting_attendance)->toBe('absent');
    $this->put($url, ['attendance' => null])->assertRedirect();
    expect($lea->fresh()->info_meeting_attendance)->toBeNull();

    $other = irMeeting('2026-12-16', [adTraining()]);
    $this->put("/admissions/infos-collectives/{$other->id}/registrations/{$lea->id}", ['attendance' => 'present'])->assertNotFound();
    $this->actingAs(adUser(['admissions.info_meetings.view' => null]))->put($url, ['attendance' => 'present'])->assertForbidden();
});

it('serves the meeting page with a number of queries independent of the registered candidates', function () {
    $meeting = irMeeting('2026-12-16', [adTraining()]);
    adCandidature(['info_meeting_id' => $meeting->id]);
    $this->actingAs(admin(twoFactor: true));
    $count = function () use ($meeting): int {
        test()->get("/admissions/infos-collectives/{$meeting->id}")->assertOk();
        Cache::flush();
        DB::flushQueryLog();
        DB::enableQueryLog();
        test()->get("/admissions/infos-collectives/{$meeting->id}")->assertOk();
        $n = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $n;
    };
    $few = $count();
    foreach (['Bravo', 'Charlie', 'Delta', 'Echo'] as $name) {
        adCandidature(['person_id' => adPerson($name)->id, 'info_meeting_id' => $meeting->id]);
    }

    expect($count())->toBe($few);
});

it('moves a candidature to another meeting or removes it from its candidature page', function () {
    $cuisine = adTraining();
    $wrong = irMeeting('2026-12-16', [$cuisine], ['title' => 'Mauvaise']);
    $right = irMeeting('2026-12-18', [$cuisine], ['title' => 'Bonne']);
    $candidature = adCandidature(['info_meeting_id' => $wrong->id]);
    $candidature->update(['info_meeting_attendance' => 'absent']);
    $this->actingAs(admin(twoFactor: true));

    $this->get("/admissions/candidatures/{$candidature->id}")->assertInertia(fn (Assert $p) => $p
        ->where('info_meetings', fn ($m) => collect($m)->pluck('id')->contains($right->id)));

    $this->put("/admissions/candidatures/{$candidature->id}", ['info_meeting_id' => $right->id])->assertSessionHasNoErrors();
    $candidature->refresh();
    expect($candidature->info_meeting_id)->toBe($right->id)->and($candidature->info_meeting_attendance)->toBeNull();

    // Sending the same meeting again changes nothing.
    $candidature->update(['info_meeting_attendance' => 'present']);
    $this->put("/admissions/candidatures/{$candidature->id}", ['info_meeting_id' => $right->id])->assertSessionHasNoErrors();
    expect($candidature->fresh()->info_meeting_attendance)->toBe('present');

    $past = irMeeting('2026-12-14', [$cuisine]);
    $this->put("/admissions/candidatures/{$candidature->id}", ['info_meeting_id' => $past->id])
        ->assertSessionHasErrors(['info_meeting_id' => 'Choisissez une info collective à venir ou en cours qui présente la formation visée.']);

    $this->put("/admissions/candidatures/{$candidature->id}", ['info_meeting_id' => null])->assertSessionHasNoErrors();
    $candidature->refresh();
    expect($candidature->info_meeting_id)->toBeNull()->and($candidature->info_meeting_attendance)->toBeNull();
});

it('keeps the registration to a past meeting when the candidature is saved', function () {
    $meeting = irMeeting('2026-12-16', [adTraining()]);
    $candidature = adCandidature(['info_meeting_id' => $meeting->id]);
    $this->travelTo(CarbonImmutable::parse('2026-12-20 10:00', 'Europe/Paris'));
    $this->actingAs(admin(twoFactor: true));

    $this->put("/admissions/candidatures/{$candidature->id}", ['info_meeting_id' => $meeting->id, 'rncp_code' => 'RNCP36004'])->assertSessionHasNoErrors();
    expect($candidature->fresh()->info_meeting_id)->toBe($meeting->id);
});

it('removes a registered candidate from the meeting page', function () {
    $meeting = irMeeting('2026-12-16', [adTraining()]);
    $candidature = adCandidature(['info_meeting_id' => $meeting->id]);
    $other = irMeeting('2026-12-17', [adTraining()]);
    $this->actingAs(admin(twoFactor: true));

    $this->delete("/admissions/infos-collectives/{$other->id}/registrations/{$candidature->id}")->assertNotFound();
    $this->actingAs(adUser(['admissions.info_meetings.view' => null]))
        ->delete("/admissions/infos-collectives/{$meeting->id}/registrations/{$candidature->id}")->assertForbidden();

    $this->actingAs(admin(twoFactor: true))
        ->delete("/admissions/infos-collectives/{$meeting->id}/registrations/{$candidature->id}")->assertRedirect();
    expect($candidature->fresh()->info_meeting_id)->toBeNull();
});
