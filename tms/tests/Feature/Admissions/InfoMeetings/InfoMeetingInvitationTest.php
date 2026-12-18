<?php

use App\Modules\Admissions\Candidatures\Candidature;
use App\Modules\Admissions\InfoMeetings\EntryForm;
use App\Modules\Admissions\InfoMeetings\EntryReview;
use App\Modules\Admissions\InfoMeetings\InfoMeeting;
use App\Modules\Admissions\InfoMeetings\InfoMeetingEntries;
use App\Modules\Admissions\InfoMeetings\InfoMeetingEntry;
use App\Modules\Admissions\InfoMeetings\InfoMeetingInvitation;
use App\Modules\Admissions\InfoMeetings\InfoMeetingInvitationMail;
use App\Modules\Admissions\InfoMeetings\InfoMeetingInvitations;
use App\Modules\Core\Companies\Company;
use App\Modules\Core\References\ReferenceItem;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Crm\People\Person;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/../Support/admissions.php';
require_once __DIR__.'/../Support/info-meetings.php';

beforeEach(function () {
    adSetUp();
    $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00', 'Europe/Paris'));
});

/** A meeting on $day (14:00-16:00, Paris) and a candidature registered to it. */
function ivSetUp(string $day = '2026-12-18', array $person = []): array
{
    $start = CarbonImmutable::parse($day.' 14:00', 'Europe/Paris');
    $meeting = imMeeting([adTraining()], ['starts_at' => $start, 'ends_at' => $start->addHours(2)]);
    $c = adCandidature(['person_id' => adPerson('Durand', $person)->id, 'info_meeting_id' => $meeting->id, 'positioning_received_on' => null]);

    return [$meeting, $c];
}

function ivToken(InfoMeeting $meeting, Candidature $c): string
{
    $url = test()->getJson("/admissions/infos-collectives/{$meeting->id}/registrations/{$c->id}/invitation")->assertOk()->json('url');

    return substr((string) $url, -40);
}

/** The form as the candidate fills it. */
function ivForm(InfoMeeting $meeting, array $over = []): array
{
    return [
        'first_name' => 'Léa', 'last_name' => 'Durand', 'birth_date' => '2004-05-12', 'mobile' => '0611223344',
        'email' => 'lea.durand@example.test', 'last_diploma' => 'CAP', 'france_travail_id' => '7654321B',
        'address_line1' => '3 rue des Lilas', 'postal_code' => '69001', 'city' => 'Lyon',
        'professional_situation_id' => ReferenceItem::query()->where('list', ReferenceList::ProfessionalSituation->value)->where('is_active', true)->orderBy('position')->firstOrFail()->id,
        'education_level_id' => crmItem(ReferenceList::EducationLevel, 'Niveau 4 (baccalauréat)')->id,
        'training_ids' => $meeting->trainingIds(), 'consent' => true, ...$over,
    ];
}

it('gives one personal link per registered candidature, the same each time, as a QR code', function () {
    [$meeting, $c] = ivSetUp();
    $this->actingAs(admin(twoFactor: true));

    $first = $this->getJson("/admissions/infos-collectives/{$meeting->id}/registrations/{$c->id}/invitation")->assertOk()
        ->assertJsonStructure(['url', 'svg', 'expires_on']);
    expect($first->json('url'))->toMatch('#/info-collective/fiche/[A-Za-z0-9]{40}$#')
        ->and($first->json('svg'))->toContain('<svg');
    $this->getJson("/admissions/infos-collectives/{$meeting->id}/registrations/{$c->id}/invitation")->assertJsonPath('url', $first->json('url'));
    expect(InfoMeetingInvitation::query()->count())->toBe(1)
        ->and(InfoMeetingInvitation::query()->sole()->token_hash)->toBe(hash('sha256', substr((string) $first->json('url'), -40)));

    $other = imMeeting([adTraining()]);
    $this->getJson("/admissions/infos-collectives/{$other->id}/registrations/{$c->id}/invitation")->assertNotFound();
    $this->actingAs(adUser(['admissions.info_meetings.view' => null]))
        ->getJson("/admissions/infos-collectives/{$meeting->id}/registrations/{$c->id}/invitation")->assertForbidden();
});

it('mails the personal link, and says when the candidate has no e-mail address', function () {
    Mail::fake();
    [$meeting, $c] = ivSetUp(person: ['email' => 'lea.durand@example.test']);
    $tom = adCandidature(['person_id' => adPerson('Martin', ['first_name' => 'Tom'])->id, 'info_meeting_id' => $meeting->id]);
    $this->actingAs(admin(twoFactor: true));

    $this->post("/admissions/infos-collectives/{$meeting->id}/registrations/{$c->id}/invitation/email")->assertRedirect()->assertSessionHasNoErrors();
    $invitation = InfoMeetingInvitation::query()->sole();
    expect($invitation->email_status)->toBe(InfoMeetingInvitation::SENT)->and($invitation->emailed_at)->not->toBeNull();
    Mail::assertSent(InfoMeetingInvitationMail::class, function (InfoMeetingInvitationMail $mail) {
        $mail->build();

        return $mail->hasTo('lea.durand@example.test')
            && preg_match('#/info-collective/fiche/[A-Za-z0-9]{40}#', $mail->text) === 1
            && str_contains($mail->text, 'Léa') && str_contains($mail->text, '18/12/2026');
    });

    $this->post("/admissions/infos-collectives/{$meeting->id}/registrations/{$tom->id}/invitation/email")
        ->assertSessionHasErrors(['email' => 'Ce candidat n\'a pas d\'adresse e-mail : imprimez sa convocation ou montrez son QR code.']);
});

it('mails every registered candidate whose record is not sent yet', function () {
    Mail::fake();
    [$meeting, $c] = ivSetUp(person: ['email' => 'lea.durand@example.test']);
    adCandidature(['person_id' => adPerson('Martin', ['first_name' => 'Tom', 'email' => 'tom@example.test'])->id, 'info_meeting_id' => $meeting->id]);
    adCandidature(['person_id' => adPerson('Petit', ['first_name' => 'Zoé'])->id, 'info_meeting_id' => $meeting->id]);
    $done = adCandidature(['person_id' => adPerson('Bernard', ['first_name' => 'Ana', 'email' => 'ana@example.test'])->id, 'info_meeting_id' => $meeting->id]);
    $this->actingAs(admin(twoFactor: true));
    $this->post('/info-collective/fiche/'.ivToken($meeting, $done), ivForm($meeting, ['last_name' => 'Bernard', 'first_name' => 'Ana']))->assertRedirect();

    $this->post("/admissions/infos-collectives/{$meeting->id}/invitations/email")->assertRedirect()
        ->assertSessionHas('status', '2 e-mail(s) envoyé(s). 1 candidat sans adresse e-mail : imprimez sa convocation ou montrez son QR code.');
    Mail::assertSent(InfoMeetingInvitationMail::class, 2);
});

it('prints one convocation page per candidate whose record is not sent, with the personal QR code', function () {
    Storage::fake('local');
    Company::factory()->default()->create(['name' => 'CAP FORMATION']);
    config(['documents.gotenberg_url' => 'http://gotenberg:3000']);
    $html = null;
    Http::fake(['gotenberg:3000/*' => function (HttpRequest $request) use (&$html) {
        foreach ($request->data() as $part) {
            if (($part['filename'] ?? null) === 'index.html') {
                $html = $part['contents'];
            }
        }

        return Http::response('%PDF-1.7 convocations', 200, ['Content-Type' => 'application/pdf']);
    }]);
    [$meeting, $c] = ivSetUp();
    adCandidature(['person_id' => adPerson('Martin', ['first_name' => 'Tom'])->id, 'info_meeting_id' => $meeting->id]);
    $this->actingAs(admin(twoFactor: true));

    $response = $this->get("/admissions/infos-collectives/{$meeting->id}/convocations.pdf")->assertOk();
    expect($response->headers->get('content-type'))->toContain('application/pdf')
        ->and($html)->toContain('Léa Durand')->toContain('Tom Martin')->toContain('18/12/2026')->toContain('Salle 2')
        ->and(substr_count((string) $html, '<svg'))->toBe(2)
        ->and(InfoMeetingInvitation::query()->count())->toBe(2);
});

it('opens the personal form, files the record with its candidature and closes the link', function () {
    [$meeting, $c] = ivSetUp();
    $this->actingAs(admin(twoFactor: true));
    $token = ivToken($meeting, $c);
    auth()->logout();

    $this->get("/info-collective/fiche/{$token}")->assertOk()->assertInertia(fn (Assert $p) => $p
        ->component('public/info-meeting')->where('state', 'open')->where('first_name', 'Léa'));
    $this->post("/info-collective/fiche/{$token}", ivForm($meeting))->assertRedirect()->assertSessionHasNoErrors();

    $entry = InfoMeetingEntry::query()->sole();
    expect($entry->candidature_id)->toBe($c->id)->and($entry->status)->toBe(InfoMeetingEntry::PENDING)
        ->and(InfoMeetingInvitation::query()->sole()->submitted_at)->not->toBeNull();
    // A used link shows « fiche envoyée », even without the session (lost cookie,
    // second click), and never files a second record.
    $this->get("/info-collective/fiche/{$token}")->assertOk()->assertInertia(fn (Assert $p) => $p->where('state', 'submitted'));
    $this->flushSession();
    $this->get("/info-collective/fiche/{$token}")->assertOk()->assertInertia(fn (Assert $p) => $p->where('state', 'submitted')->missing('form'));
    $this->post("/info-collective/fiche/{$token}", ivForm($meeting))->assertOk()->assertInertia(fn (Assert $p) => $p->where('state', 'submitted'));
    expect(InfoMeetingEntry::query()->count())->toBe(1);
});

it('refuses an expired link and the link of a candidature taken off the meeting', function () {
    [$meeting, $c] = ivSetUp();
    $this->actingAs(admin(twoFactor: true));
    $token = ivToken($meeting, $c);

    $c->update(['info_meeting_id' => null]);
    $this->get("/info-collective/fiche/{$token}")->assertNotFound();
    $c->update(['info_meeting_id' => $meeting->id]);
    $this->get("/info-collective/fiche/{$token}")->assertOk();

    auth()->logout();
    $this->flushSession();
    $this->travelTo(CarbonImmutable::parse('2027-01-20 10:00', 'Europe/Paris'));
    $this->get("/info-collective/fiche/{$token}")->assertNotFound();
});

it('validates a personal record on its candidate: person and candidature completed, present on the meeting day', function () {
    [$meeting, $c] = ivSetUp('2026-12-15');
    $c->update(['last_diploma' => 'Brevet']);
    $this->actingAs($by = admin(twoFactor: true));
    $this->post('/info-collective/fiche/'.ivToken($meeting, $c), ivForm($meeting))->assertRedirect();
    $entry = InfoMeetingEntry::query()->sole();

    $preview = app(EntryReview::class)->preview($entry, null, $by);
    expect($preview['linked']['person_id'])->toBe($c->person_id);
    ['notes' => $notes] = app(EntryReview::class)->validate($entry, ['person_id' => null], $by);

    $c->refresh();
    expect(Person::query()->count())->toBe(1)
        ->and(Person::query()->find($c->person_id)->mobile)->toBe('+33611223344')
        ->and($c->france_travail_id)->toBe('7654321B')
        ->and($c->last_diploma)->toBe('Brevet')
        ->and($c->info_meeting_attendance)->toBe('present')
        ->and(Candidature::query()->count())->toBe(1)
        ->and($notes)->toContain('Candidature complétée pour CAP Cuisine.');
});

it('completes an open candidature instead of skipping it on the shared QR code too', function () {
    $meeting = imMeeting([adTraining()]);
    $c = adCandidature(['person_id' => adPerson('Durand', ['mobile' => '0611223344'])->id]);
    $by = admin(twoFactor: true);
    $entry = app(InfoMeetingEntries::class)->submit($meeting,
        EntryForm::validate($meeting, ivForm($meeting)), InfoMeetingEntry::PUBLIC, null);

    ['notes' => $notes] = app(EntryReview::class)->validate($entry, ['person_id' => $c->person_id], $by);

    expect($c->fresh()->france_travail_id)->toBe('7654321B')->and($notes)->toContain('Candidature complétée pour CAP Cuisine.');
});

it('shows where each registered candidate is with the personal record', function () {
    [$meeting, $c] = ivSetUp(person: ['email' => 'lea.durand@example.test']);
    $tom = adCandidature(['person_id' => adPerson('Martin', ['first_name' => 'Tom'])->id, 'info_meeting_id' => $meeting->id]);
    $this->actingAs(admin(twoFactor: true));
    $this->post('/info-collective/fiche/'.ivToken($meeting, $c), ivForm($meeting))->assertRedirect();

    $this->get("/admissions/infos-collectives/{$meeting->id}")->assertInertia(fn (Assert $p) => $p
        ->where('registrations.0.candidature_id', $c->id)
        ->where('registrations.0.form', 'submitted')
        ->where('registrations.0.has_email', true)
        ->where('registrations.1.candidature_id', $tom->id)
        ->where('registrations.1.form', 'none')
        ->where('registrations.1.has_email', false));
});

it('files one record only when the same link is sent twice at once', function () {
    [$meeting, $c] = ivSetUp();
    $this->actingAs(admin(twoFactor: true));
    $token = ivToken($meeting, $c);
    $invitation = InfoMeetingInvitations::findByToken($token);
    $clean = EntryForm::validate($meeting, ivForm($meeting));

    // Both clicks found the link open; the second is saved after the first.
    $service = app(InfoMeetingInvitations::class);
    expect($service->submit($invitation, $clean))->not->toBeNull()
        ->and($service->submit($invitation, $clean))->toBeNull()
        ->and(InfoMeetingEntry::query()->count())->toBe(1);
});

it('fills the personal form in with what is already known, which the candidate may send back as is', function () {
    [$meeting, $c] = ivSetUp(person: ['email' => 'lea.durand@example.test', 'mobile' => '0611223344', 'city' => 'Lyon', 'birth_date' => '2004-05-12']);
    $c->update(['france_travail_id' => '7654321B', 'last_diploma' => 'CAP']);
    $this->actingAs(admin(twoFactor: true));
    $token = ivToken($meeting, $c);
    auth()->logout();

    $prefill = null;
    $this->get("/info-collective/fiche/{$token}")->assertOk()->assertInertia(function (Assert $p) use (&$prefill) {
        $p->where('prefill.last_name', 'Durand')->where('prefill.first_name', 'Léa')
            ->where('prefill.email', 'lea.durand@example.test')->where('prefill.city', 'Lyon')->where('prefill.birth_date', '2004-05-12')
            ->where('prefill.france_travail_id', '7654321B')->where('prefill.last_diploma', 'CAP')
            ->missing('prefill.consent');
        $prefill = $p->toArray()['props']['prefill'];
    });
    expect($prefill['training_ids'])->toBe([$c->training_id])->and($prefill['mobile'])->not->toBeEmpty();

    // Sent back as is (with the consent and what was missing), the record is valid.
    $this->post("/info-collective/fiche/{$token}", [...$prefill, ...array_filter(ivForm($meeting), fn ($v, $k) => ($prefill[$k] ?? null) === null || $prefill[$k] === '', ARRAY_FILTER_USE_BOTH), 'consent' => true])
        ->assertRedirect()->assertSessionHasNoErrors();
    expect(InfoMeetingEntry::query()->count())->toBe(1);

    // The shared QR code never fills anything in.
    $meeting->forceFill(['token_hash' => hash('sha256', $shared = str_repeat('Q', 40)), 'token_encrypted' => $shared])->save();
    $this->get("/info-collective/{$shared}")->assertInertia(fn (Assert $p) => $p->missing('prefill'));
});
