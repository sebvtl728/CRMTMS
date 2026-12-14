<?php

use App\Modules\Admissions\InfoMeetings\EntryReview;
use App\Modules\Admissions\InfoMeetings\InfoMeetingInvitation;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/../Support/admissions.php';
require_once __DIR__.'/../Support/info-meetings.php';

beforeEach(function () {
    adSetUp();
    $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00', 'Europe/Paris'));
});

/** A meeting with 4 registered candidatures: 2 present, 1 absent, 1 not marked. */
function stMeeting(array $attrs = []): array
{
    $meeting = imMeeting([adTraining()], $attrs);
    $c = [];
    foreach (['Durand' => 'present', 'Martin' => 'present', 'Petit' => 'absent', 'Bernard' => null] as $name => $attendance) {
        $c[$name] = adCandidature(['person_id' => adPerson($name)->id, 'info_meeting_id' => $meeting->id]);
        $c[$name]->forceFill(['info_meeting_attendance' => $attendance])->save();
    }

    return [$meeting, $c];
}

it('shows the figures of a meeting: registered, attendance, records filled and candidatures from the QR code', function () {
    [$meeting, $c] = stMeeting();
    InfoMeetingInvitation::query()->create(['info_meeting_id' => $meeting->id, 'candidature_id' => $c['Durand']->id,
        'token_hash' => str_repeat('a', 64), 'token_encrypted' => 'x', 'expires_at' => now()->addDays(3)])->forceFill(['submitted_at' => now()])->save();
    $by = admin(twoFactor: true);
    app(EntryReview::class)->validate(irEntry($meeting, ['last_name' => 'Nouveau', 'first_name' => 'Tom', 'mobile' => '0699887766', 'email' => 'tom@example.test']), ['person_id' => null], $by);

    $this->actingAs($by)->get("/admissions/infos-collectives/{$meeting->id}")->assertInertia(fn (Assert $p) => $p
        ->where('stats', [
            // Tom, opened from a record of the day, is registered and present.
            'registered' => 5, 'present' => 3, 'absent' => 1, 'unmarked' => 1, 'rate' => 75,
            'forms_filled' => 1, 'qr_candidatures' => 1, 'tests_sent' => 0, 'interviews' => 0,
        ]));
});

it('counts the registered and their attendance on the list of meetings, in a bounded number of queries', function () {
    [$meeting] = stMeeting(['starts_at' => CarbonImmutable::parse('2026-12-18 14:00', 'Europe/Paris'), 'ends_at' => CarbonImmutable::parse('2026-12-18 16:00', 'Europe/Paris')]);
    $this->actingAs($admin = admin(twoFactor: true))->get('/admissions/infos-collectives')->assertInertia(fn (Assert $p) => $p
        ->where('meetings.data.0.id', $meeting->id)
        ->where('meetings.data.0.attendance', ['registered' => 4, 'present' => 2, 'absent' => 1]));

    DB::enableQueryLog();
    $this->get('/admissions/infos-collectives');
    $few = count(DB::getQueryLog());
    stMeeting(['starts_at' => CarbonImmutable::parse('2026-12-19 14:00', 'Europe/Paris'), 'ends_at' => CarbonImmutable::parse('2026-12-19 16:00', 'Europe/Paris')]);
    DB::flushQueryLog();
    $this->get('/admissions/infos-collectives');
    expect(count(DB::getQueryLog()))->toBe($few);
});

it('filters the candidates by their info meeting attendance and exports it', function () {
    [, $c] = stMeeting(['title' => 'Info Hôtellerie', 'starts_at' => CarbonImmutable::parse('2026-12-15 14:00', 'Europe/Paris'), 'ends_at' => CarbonImmutable::parse('2026-12-15 16:00', 'Europe/Paris')]);
    adCandidature(['person_id' => adPerson('Libre')->id]);
    $this->actingAs(admin(twoFactor: true));

    $ids = fn (string $value) => collect($this->get("/admissions/candidatures?onglet=tous&info_coll={$value}")->viewData('page')['props']['rows']['data'])->pluck('id')->sort()->values()->all();
    expect($ids('present'))->toBe(collect([$c['Durand']->id, $c['Martin']->id])->sort()->values()->all())
        ->and($ids('absent'))->toBe([$c['Petit']->id])
        ->and($ids('non_note'))->toBe([$c['Bernard']->id])
        ->and($ids('inscrit'))->toHaveCount(4)
        ->and($ids('n_importe'))->toHaveCount(5);

    $csv = $this->get('/admissions/candidatures/export?onglet=tous&info_coll=absent')->streamedContent();
    expect(explode("\r\n", substr($csv, 3))[0])->toEndWith('"Info collective";"Présence info collective"')
        ->and($csv)->toContain('"Info Hôtellerie · 15/12/2026";Absent');
});
