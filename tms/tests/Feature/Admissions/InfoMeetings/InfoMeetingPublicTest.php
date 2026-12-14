<?php

use App\Modules\Admissions\CustomFields\CustomFieldValues;
use App\Modules\Admissions\InfoMeetings\InfoMeeting;
use App\Modules\Admissions\InfoMeetings\InfoMeetingEntries;
use App\Modules\Admissions\InfoMeetings\InfoMeetingEntry;
use App\Modules\Admissions\InfoMeetings\InfoMeetingLink;
use App\Modules\Core\CustomFields\CustomFieldDefinition;
use App\Modules\Core\References\ReferenceList;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/../Support/admissions.php';
require_once __DIR__.'/../Support/info-meetings.php';

beforeEach(function () {
    adSetUp();
    $this->travelTo(CarbonImmutable::parse('2026-12-15 13:30', 'Europe/Paris'));
});

/** Opens the link of $meeting as an admin, then signs out; returns the token. */
function imOpen(InfoMeeting $meeting): string
{
    $token = app(InfoMeetingLink::class)->open($meeting, admin(twoFactor: true));
    Auth::logout();

    return $token;
}

/** @return array<string, mixed> */
function imForm(InfoMeeting $meeting, array $overrides = []): array
{
    return [
        'civility' => 'Mme',
        'first_name' => 'Léa',
        'last_name' => 'Martin',
        'birth_date' => '2001-04-03',
        'mobile' => '06 11 22 33 44',
        'email' => 'lea.martin@example.test',
        'address_line1' => '3 rue des Lilas',
        'postal_code' => '69001',
        'city' => 'Lyon',
        'professional_situation_id' => crmItem(ReferenceList::ProfessionalSituation, imFirstLabel(ReferenceList::ProfessionalSituation))->id,
        'education_level_id' => crmItem(ReferenceList::EducationLevel, 'Niveau 4 (baccalauréat)')->id,
        'last_diploma' => 'Bac pro',
        'france_travail_id' => '1234567A',
        'training_ids' => [$meeting->trainingIds()[0]],
        'consent' => true,
        ...$overrides,
    ];
}

function imFirstLabel(ReferenceList $list): string
{
    return (string) DB::table('reference_items')->where('list', $list->value)->where('is_active', true)->orderBy('position')->value('label');
}

it('shows the meeting and its trainings, never another record', function () {
    $meeting = imMeeting();
    $meeting->entries()->create(['source' => InfoMeetingEntry::PUBLIC, 'data' => ['last_name' => 'Secret'], 'consent_at' => now(), 'submitted_at' => now()]);
    $token = imOpen($meeting);

    $this->get("/info-collective/{$token}")->assertOk()
        ->assertDontSee('Secret')
        ->assertInertia(fn (Assert $p) => $p->component('public/info-meeting')
            ->where('state', 'open')
            ->where('title', 'Info collective Hôtellerie')
            ->has('form.training_options', 2));
});

it('answers the same invalid page for every unusable link', function () {
    $meeting = imMeeting();
    $token = imOpen($meeting);
    $invalid = fn (string $t) => $this->get("/info-collective/{$t}")->assertNotFound()
        ->assertInertia(fn (Assert $p) => $p->component('public/info-meeting')->where('state', 'invalid')->missing('title'));

    $invalid(str_repeat('a', 40));
    app(InfoMeetingLink::class)->close($meeting);
    $invalid($token);

    $old = imOpen($meeting);
    $new = imOpen($meeting->fresh());
    $invalid($old);
    $this->get("/info-collective/{$new}")->assertOk();

    $this->travelTo(CarbonImmutable::parse('2026-12-16 09:00', 'Europe/Paris'));
    $invalid($new);
    $this->travelTo(CarbonImmutable::parse('2026-12-15 15:00', 'Europe/Paris'));
    $meeting->fresh()->delete();
    $invalid($new);
});

it('opens the link from the day before the meeting, not earlier', function () {
    $at = fn (string $day) => ['starts_at' => CarbonImmutable::parse($day.' 14:00', 'Europe/Paris'), 'ends_at' => CarbonImmutable::parse($day.' 16:00', 'Europe/Paris')];
    $later = imMeeting(null, $at('2026-12-17'));
    $tomorrow = imMeeting(null, $at('2026-12-16'));
    $this->actingAs(admin(twoFactor: true));

    $this->postJson("/admissions/infos-collectives/{$later->id}/link")->assertStatus(409)
        ->assertJsonPath('message', 'Le lien s\'ouvre la veille ou le jour de l\'info collective.');
    $this->get("/admissions/infos-collectives/{$later->id}")->assertInertia(fn (Assert $p) => $p->where('can_open_link', false));

    $this->get("/admissions/infos-collectives/{$tomorrow->id}")->assertInertia(fn (Assert $p) => $p->where('can_open_link', true)->where('link', null));
    $this->postJson("/admissions/infos-collectives/{$tomorrow->id}/link")->assertOk();
    $token = InfoMeetingLink::current($tomorrow->fresh());
    $this->get("/admissions/infos-collectives/{$tomorrow->id}")->assertInertia(fn (Assert $p) => $p->has('link.svg'));
    Auth::logout();

    // The day before and the day of the meeting, then never again.
    $this->get("/info-collective/{$token}")->assertOk();
    $this->travelTo(CarbonImmutable::parse('2026-12-16 18:00', 'Europe/Paris'));
    $this->get("/info-collective/{$token}")->assertOk();
    $this->travelTo(CarbonImmutable::parse('2026-12-17 08:00', 'Europe/Paris'));
    $this->get("/info-collective/{$token}")->assertNotFound();
});

it('stores a pending public record, encrypted, without the address of the device', function () {
    $meeting = imMeeting();
    $token = imOpen($meeting);

    $this->post("/info-collective/{$token}", imForm($meeting))->assertRedirect()->assertSessionHasNoErrors();

    $entry = InfoMeetingEntry::query()->sole();
    expect($entry->status)->toBe(InfoMeetingEntry::PENDING)
        ->and($entry->source)->toBe(InfoMeetingEntry::PUBLIC)
        ->and($entry->data['last_name'])->toBe('Martin')
        ->and($entry->data)->not->toHaveKey('consent')
        ->and($entry->consent_at)->not->toBeNull()
        ->and(DB::table('info_meeting_entries')->value('data'))->not->toContain('Martin')
        ->and(json_encode(DB::table('info_meeting_entries')->first()))->not->toContain('127.0.0.1');
});

it('requires the consent, a training of the meeting and the identity', function () {
    $meeting = imMeeting();
    $token = imOpen($meeting);
    $other = adTraining('BTS MCO', 'RNCP38362', 'Métiers supports');

    $this->post("/info-collective/{$token}", imForm($meeting, ['consent' => false, 'training_ids' => [$other->id], 'last_name' => '', 'mobile' => '']))
        ->assertSessionHasErrors(['consent', 'training_ids.0', 'last_name', 'mobile']);
    expect(InfoMeetingEntry::query()->count())->toBe(0);
});

it('leaves the file and social security fields out of the public form', function () {
    $meeting = imMeeting();
    $text = CustomFieldDefinition::query()->create(['entity' => CustomFieldValues::ENTITY, 'label' => 'Permis B', 'type' => 'boolean', 'position' => 1]);
    $nir = CustomFieldDefinition::query()->create(['entity' => CustomFieldValues::ENTITY, 'label' => 'N° de sécurité sociale', 'type' => 'nir', 'position' => 2]);
    CustomFieldDefinition::query()->create(['entity' => CustomFieldValues::ENTITY, 'label' => 'CV', 'type' => 'file', 'position' => 3]);
    $token = imOpen($meeting);

    $this->get("/info-collective/{$token}")->assertInertia(fn (Assert $p) => $p->has('form.custom_fields', 1)->where('form.custom_fields.0.label', 'Permis B'));

    $this->post("/info-collective/{$token}", imForm($meeting, ['custom_values' => [$text->id => true, $nir->id => '255081416802538']]))->assertSessionHasNoErrors();
    expect(InfoMeetingEntry::query()->sole()->data['custom_values'])->toBe([$text->id => true]);
});

it('stops at 200 records per meeting', function () {
    $meeting = imMeeting();
    $token = imOpen($meeting);
    DB::table('info_meeting_entries')->insert(array_map(fn () => [
        'id' => (string) Str::uuid7(), 'tenant_id' => tenant()->id, 'info_meeting_id' => $meeting->id,
        'status' => 'discarded', 'source' => 'public', 'consent_at' => now(), 'submitted_at' => now(), 'candidature_ids' => '[]',
        'created_at' => now(), 'updated_at' => now(),
    ], range(1, InfoMeetingEntries::MAX)));

    $this->post("/info-collective/{$token}", imForm($meeting))->assertStatus(409);
    expect(InfoMeetingEntry::query()->count())->toBe(InfoMeetingEntries::MAX);
});

it('lets a whole room on one address send its records', function () {
    $meeting = imMeeting();
    $token = imOpen($meeting);

    foreach (range(1, 25) as $i) {
        $this->post("/info-collective/{$token}", imForm($meeting, ['last_name' => "Martin{$i}"]))->assertRedirect();
    }
    expect(InfoMeetingEntry::query()->count())->toBe(25);
});

it('shows the open link and its QR code on the meeting page, then closes it', function () {
    $meeting = imMeeting();
    $this->actingAs(admin(twoFactor: true));

    $url = $this->postJson("/admissions/infos-collectives/{$meeting->id}/link")->assertOk()->json('url');
    $this->get("/admissions/infos-collectives/{$meeting->id}")
        ->assertInertia(fn (Assert $p) => $p->where('link.url', $url)->where('can_open_link', true)->has('link.svg'));

    $this->deleteJson("/admissions/infos-collectives/{$meeting->id}/link")->assertOk();
    $this->get("/admissions/infos-collectives/{$meeting->id}")->assertInertia(fn (Assert $p) => $p->where('link', null));
});
