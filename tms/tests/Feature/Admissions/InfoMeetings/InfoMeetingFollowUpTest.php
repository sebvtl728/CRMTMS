<?php

use App\Modules\Admissions\Candidatures\Candidature;
use App\Modules\Admissions\Candidatures\CandidatureStatus;
use App\Modules\Admissions\InfoMeetings\EntryReview;
use App\Modules\Admissions\InfoMeetings\InfoMeeting;
use App\Modules\Admissions\InfoMeetings\InfoMeetingRegistration;
use App\Modules\Admissions\InfoMeetings\InfoMeetingRegistrations;
use App\Modules\Admissions\InfoMeetings\InfoMeetingReminderMail;
use App\Modules\Admissions\Positioning\PositioningSending;
use App\Modules\Core\Todo\TodoSources;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/../Support/admissions.php';
require_once __DIR__.'/../Support/info-meetings.php';
require_once __DIR__.'/../Support/positioning.php';

beforeEach(function () {
    adSetUp();
    fakeImportDisk();
    $this->travelTo(CarbonImmutable::parse('2026-12-15 17:00', 'Europe/Paris'));
});

/** Today's meeting (14:00-16:00) presenting $training. */
function fuMeeting($training, string $day = '2026-12-15', array $attrs = []): InfoMeeting
{
    $start = CarbonImmutable::parse($day.' 14:00', 'Europe/Paris');

    return imMeeting([$training], ['starts_at' => $start, 'ends_at' => $start->addHours(2), ...$attrs]);
}

function fuRegister(InfoMeeting $meeting, $training, string $name, ?string $attendance, array $attrs = [], array $person = []): Candidature
{
    $c = adCandidature(['person_id' => adPerson($name, ['email' => strtolower($name).'@example.test', ...$person])->id,
        'training_id' => $training->id, 'positioning_received_on' => null]);
    $c->forceFill(['info_meeting_id' => $meeting->id, 'info_meeting_attendance' => $attendance, ...$attrs])->save();

    return $c->refresh();
}

it('keeps a history of registrations: a correction forgets the meeting, a move keeps it', function () {
    $training = adTraining();
    [$first, $second] = [fuMeeting($training), fuMeeting($training, '2027-01-08')];
    $absent = fuRegister($first, $training, 'Petit', 'absent');
    $wrong = fuRegister($first, $training, 'Martin', null);
    $by = admin(twoFactor: true);

    $wrong->update(['info_meeting_id' => $second->id]);
    InfoMeetingRegistrations::move($first, $absent, $second->id, $by);

    expect(InfoMeetingRegistration::query()->where('info_meeting_id', $first->id)->pluck('candidature_id')->all())->toBe([$absent->id])
        ->and(InfoMeetingRegistration::query()->where('info_meeting_id', $first->id)->sole()->only(['attendance', 'moved_to_meeting_id']))
        ->toBe(['attendance' => 'absent', 'moved_to_meeting_id' => $second->id])
        ->and($absent->fresh()->only(['info_meeting_id', 'info_meeting_attendance']))->toBe(['info_meeting_id' => $second->id, 'info_meeting_attendance' => null])
        ->and(InfoMeetingRegistration::query()->where('info_meeting_id', $second->id)->count())->toBe(2);

    $this->actingAs($by)->get("/admissions/infos-collectives/{$first->id}")->assertInertia(fn (Assert $p) => $p
        ->where('stats.registered', 1)->where('stats.absent', 1)
        ->where('registrations.0.moved_to.day', '2027-01-08'));
});

it('lists the present by stage with their dates, for the follow-up', function () {
    $training = adTraining();
    $meeting = fuMeeting($training);
    fuRegister($meeting, $training, 'Durand', 'present');
    fuRegister($meeting, $training, 'Martin', 'present', ['status' => CandidatureStatus::PositioningReceived->value, 'positioning_sent_on' => '2026-12-10', 'positioning_received_on' => '2026-12-14']);

    $this->actingAs(admin(twoFactor: true))->get("/admissions/infos-collectives/{$meeting->id}")->assertInertia(fn (Assert $p) => $p
        ->where('registrations.0.name', 'Léa Durand')->where('registrations.0.stage', 'identified')
        ->where('registrations.1.stage', 'positioning_received')->where('registrations.1.positioning_received_on', '2026-12-14')
        ->where('can_follow_up', true)
        ->has('follow_up_meetings'));
});

it('sends the positioning test to every present candidate still to test, and says who was skipped', function () {
    Queue::fake();
    $training = adTraining();
    posTest('Test cuisine', [$training->das_id]);
    $meeting = fuMeeting($training);
    $lea = fuRegister($meeting, $training, 'Durand', 'present');
    $noMail = fuRegister($meeting, $training, 'Petit', 'present', person: ['email' => null]);
    fuRegister($meeting, $training, 'Martin', 'absent');
    fuRegister($meeting, $training, 'Bernard', 'present', ['status' => CandidatureStatus::Interview->value]);
    $this->actingAs(admin(twoFactor: true));

    $this->post("/admissions/infos-collectives/{$meeting->id}/follow-up/tests")->assertRedirect()
        ->assertSessionHas('status', '1 test(s) envoyé(s). Non envoyé : Léa Petit (pas d\'adresse e-mail).');

    expect(PositioningSending::query()->pluck('candidature_id')->all())->toBe([$lea->id])
        ->and($lea->fresh()->status)->toBe(CandidatureStatus::PositioningSent)
        ->and($noMail->fresh()->status)->toBe(CandidatureStatus::Identified);
});

it('moves one or all absent candidates to another meeting presenting their training', function () {
    $training = adTraining();
    $meeting = fuMeeting($training);
    $next = fuMeeting($training, '2027-01-08');
    $a = fuRegister($meeting, $training, 'Petit', 'absent');
    $b = fuRegister($meeting, $training, 'Martin', 'absent');
    $present = fuRegister($meeting, $training, 'Durand', 'present');
    $this->actingAs(admin(twoFactor: true));

    $this->post("/admissions/infos-collectives/{$meeting->id}/registrations/{$a->id}/move", ['info_meeting_id' => $next->id])->assertRedirect()->assertSessionHasNoErrors();
    expect($a->fresh()->info_meeting_id)->toBe($next->id);
    $this->post("/admissions/infos-collectives/{$meeting->id}/registrations/{$present->id}/move", ['info_meeting_id' => $next->id])->assertStatus(409);

    $this->post("/admissions/infos-collectives/{$meeting->id}/absents/move", ['info_meeting_id' => $next->id])
        ->assertSessionHas('status', '1 absent(s) réinscrit(s).');
    expect($b->fresh()->info_meeting_id)->toBe($next->id)
        ->and(InfoMeetingRegistration::query()->where('info_meeting_id', $meeting->id)->count())->toBe(3);
});

it('reminds absent candidates by e-mail with the next meetings of their training', function () {
    Mail::fake();
    $training = adTraining();
    $meeting = fuMeeting($training, attrs: ['title' => 'Info Cuisine']);
    fuMeeting($training, '2027-01-08', ['title' => 'Info Cuisine janvier', 'location' => 'Salle 3']);
    $a = fuRegister($meeting, $training, 'Petit', 'absent');
    fuRegister($meeting, $training, 'Martin', 'absent', person: ['email' => null]);
    $this->actingAs(admin(twoFactor: true));

    $this->post("/admissions/infos-collectives/{$meeting->id}/absents/remind")
        ->assertSessionHas('status', '1 relance(s) envoyée(s). 1 absent sans adresse e-mail.');
    Mail::assertSent(InfoMeetingReminderMail::class, function (InfoMeetingReminderMail $mail) {
        $mail->build();

        return $mail->hasTo('petit@example.test') && str_contains($mail->text, 'Info Cuisine janvier') && str_contains($mail->text, '08/01/2027 à 14:00, Salle 3');
    });
    expect(InfoMeetingRegistration::query()->where('candidature_id', $a->id)->sole()->only(['reminder_status']))->toBe(['reminder_status' => 'sent']);

    // Reminded already: « Relancer tous » skips them.
    $this->post("/admissions/infos-collectives/{$meeting->id}/absents/remind")->assertSessionHas('status', '0 relance(s) envoyée(s). 1 absent sans adresse e-mail.');
});

it('counts the follow-up still to do in « À traiter » and in the figures', function () {
    $training = adTraining();
    $meeting = fuMeeting($training);
    fuRegister($meeting, $training, 'Durand', 'present');
    fuRegister($meeting, $training, 'Martin', 'present', ['status' => CandidatureStatus::Interview->value, 'positioning_sent_on' => '2026-12-10']);
    fuRegister($meeting, $training, 'Petit', 'absent');
    $admin = admin(twoFactor: true);

    expect(collect(TodoSources::for($admin))->firstWhere('key', 'admissions.info_meeting_follow_up')['count'])->toBe(2);

    $this->actingAs($admin)->get("/admissions/infos-collectives/{$meeting->id}")->assertInertia(fn (Assert $p) => $p
        ->where('stats.tests_sent', 1)->where('stats.interviews', 1));
});

it('registers the candidatures opened from a record of the meeting, present when sent on its day', function () {
    $training = adTraining();
    $meeting = fuMeeting($training, attrs: ['starts_at' => CarbonImmutable::parse('2026-12-15 14:00', 'Europe/Paris'), 'ends_at' => CarbonImmutable::parse('2026-12-15 18:00', 'Europe/Paris')]);
    $entry = irEntry($meeting);

    ['entry' => $done] = app(EntryReview::class)->validate($entry, ['person_id' => null], admin(twoFactor: true));

    $created = Candidature::query()->findOrFail($done->candidature_ids[0]);
    expect($created->only(['info_meeting_id', 'info_meeting_attendance']))->toBe(['info_meeting_id' => $meeting->id, 'info_meeting_attendance' => 'present'])
        ->and(InfoMeetingRegistration::query()->where('info_meeting_id', $meeting->id)->where('candidature_id', $created->id)->value('attendance'))->toBe('present');
});

it('asks for the pathway of a present candidate before the test, and sets it from the follow-up', function () {
    Queue::fake();
    $training = adTraining();
    posTest('Test cuisine', [$training->das_id]);
    $meeting = fuMeeting($training);
    $lea = fuRegister($meeting, $training, 'Durand', 'present', ['pathway' => null]);
    $this->actingAs(admin(twoFactor: true));

    $this->post("/admissions/infos-collectives/{$meeting->id}/follow-up/tests")
        ->assertSessionHas('status', '0 test(s) envoyé(s). Non envoyé : Léa Durand (parcours à choisir).');

    $this->post("/admissions/infos-collectives/{$meeting->id}/registrations/{$lea->id}/pathway", ['pathway' => 'trainee'])->assertRedirect()->assertSessionHasNoErrors();
    expect($lea->fresh()->pathway?->value)->toBe('trainee');
    $this->get("/admissions/infos-collectives/{$meeting->id}")->assertInertia(fn (Assert $p) => $p->where('registrations.0.pathway', 'trainee')->has('pathways', 2));

    $this->post("/admissions/infos-collectives/{$meeting->id}/follow-up/tests")->assertSessionHas('status', '1 test(s) envoyé(s).');
});
