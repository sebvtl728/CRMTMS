<?php

use App\Exceptions\UserFacingHttpException;
use App\Modules\Admissions\Candidatures\Candidature;
use App\Modules\Admissions\Candidatures\CandidatureStatus;
use App\Modules\Admissions\CustomFields\CustomFieldValues;
use App\Modules\Admissions\InfoMeetings\EntryForm;
use App\Modules\Admissions\InfoMeetings\EntryReview;
use App\Modules\Admissions\InfoMeetings\InfoMeeting;
use App\Modules\Admissions\InfoMeetings\InfoMeetingEntries;
use App\Modules\Admissions\InfoMeetings\InfoMeetingEntry;
use App\Modules\Admissions\Permissions;
use App\Modules\Catalogue\Training;
use App\Modules\Core\Access\AccessScope;
use App\Modules\Core\CustomFields\CustomFieldDefinition;
use App\Modules\Core\References\ReferenceItem;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Crm\People\Person;
use App\Modules\Crm\Permissions as CrmPermissions;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/../Support/admissions.php';
require_once __DIR__.'/../Support/info-meetings.php';

beforeEach(function () {
    adSetUp();
    $this->travelTo(CarbonImmutable::parse('2026-12-15 16:30', 'Europe/Paris'));
});

function irSituation(): ReferenceItem
{
    return ReferenceItem::query()->where('list', ReferenceList::ProfessionalSituation->value)->where('is_active', true)->orderBy('position')->firstOrFail();
}

/** A pending public entry of $meeting typed with $overrides. */
function irEntry(InfoMeeting $meeting, array $overrides = []): InfoMeetingEntry
{
    $clean = EntryForm::validate($meeting, [
        'first_name' => 'Léa', 'last_name' => 'Martin', 'birth_date' => '2001-04-03', 'mobile' => '0611223344',
        'email' => 'lea.martin@example.test', 'address_line1' => '3 rue des Lilas', 'postal_code' => '69001', 'city' => 'Lyon',
        'professional_situation_id' => irSituation()->id,
        'education_level_id' => crmItem(ReferenceList::EducationLevel, 'Niveau 4 (baccalauréat)')->id,
        'last_diploma' => 'Bac pro', 'france_travail_id' => '1234567A',
        'training_ids' => $meeting->trainingIds(), 'consent' => true,
        ...$overrides,
    ]);

    return app(InfoMeetingEntries::class)->submit($meeting, $clean, InfoMeetingEntry::PUBLIC, null);
}

it('keeps public records pending until a manager validates them', function () {
    $meeting = imMeeting();
    irEntry($meeting);
    irEntry($meeting);

    expect(InfoMeetingEntry::query()->where('status', InfoMeetingEntry::PENDING)->count())->toBe(2)
        ->and(Person::query()->where('last_name', 'Martin')->exists())->toBeFalse()
        ->and(Candidature::query()->count())->toBe(0);
});

it('creates a new person and one candidature per training ticked', function () {
    $origin = crmItem(ReferenceList::ContactOrigin, 'Réseau');
    $field = CustomFieldDefinition::query()->create(['entity' => CustomFieldValues::ENTITY, 'label' => 'Permis B', 'type' => 'boolean', 'position' => 1]);
    $responsible = admin();
    $meeting = imMeeting(null, ['origin_id' => $origin->id, 'responsible_user_id' => $responsible->id]);
    $entry = irEntry($meeting, ['custom_values' => [$field->id => true]]);
    $by = admin(twoFactor: true);

    ['entry' => $done] = app(EntryReview::class)->validate($entry, ['person_id' => null], $by);

    $person = Person::query()->where('last_name', 'Martin')->sole();
    expect($person->is_individual)->toBeTrue()
        ->and($person->address_line1)->toBe('3 rue des Lilas')
        ->and($person->das()->pluck('reference_items.id')->all())->toBe([$meeting->das_id])
        ->and($person->professional_situation_id)->toBe(irSituation()->id);
    $candidatures = Candidature::query()->where('person_id', $person->id)->orderBy('number')->get();
    expect($candidatures)->toHaveCount(2)
        ->and($candidatures->pluck('training_id')->sort()->values()->all())->toBe(collect($meeting->trainingIds())->sort()->values()->all())
        ->and($candidatures->every(fn (Candidature $c) => $c->status === CandidatureStatus::Identified && $c->das_id === $meeting->das_id
            && $c->origin_id === $origin->id && $c->responsible_user_id === $responsible->id && $c->france_travail_id === '1234567A'
            && $c->last_diploma === 'Bac pro' && ($c->custom_values[$field->id] ?? null) === true))->toBeTrue();
    expect($done->status)->toBe(InfoMeetingEntry::VALIDATED)
        ->and($done->person_id)->toBe($person->id)
        ->and($done->candidature_ids)->toHaveCount(2)
        ->and($done->data)->toBeNull()
        ->and($done->reviewed_by)->toBe($by->id);
});

it('completes an existing person, shows the differences and replaces only what is ticked', function () {
    $meeting = imMeeting();
    $lea = makePerson('Martin', ['first_name' => 'Léa', 'email' => 'old@example.test', 'mobile' => null, 'city' => 'Lyon']);
    $entry = irEntry($meeting);
    $by = admin(twoFactor: true);

    $preview = app(EntryReview::class)->preview($entry, $lea->id, $by);
    expect(array_column($preview['similar'], 'id'))->toContain($lea->id)
        ->and(collect($preview['differences'])->firstWhere('field', 'email'))->toMatchArray(['crm' => 'old@example.test', 'entry' => 'lea.martin@example.test'])
        ->and($preview['can_update_person'])->toBeTrue();

    app(EntryReview::class)->validate($entry, ['person_id' => $lea->id, 'replace' => []], $by);
    expect($lea->fresh()->email)->toBe('old@example.test')->and($lea->fresh()->mobile)->not->toBeNull();

    $second = irEntry($meeting);
    app(EntryReview::class)->validate($second, ['person_id' => $lea->id, 'replace' => ['email']], $by);
    expect($lea->fresh()->email)->toBe('lea.martin@example.test')
        ->and(Candidature::query()->where('person_id', $lea->id)->count())->toBe(2);
});

it('does not open a second candidature for the same training', function () {
    $meeting = imMeeting();
    $lea = makePerson('Martin', ['first_name' => 'Léa', 'city' => 'Lyon']);
    adCandidature(['person_id' => $lea->id, 'training_id' => $meeting->trainingIds()[0]]);
    $entry = irEntry($meeting);

    ['entry' => $done, 'notes' => $notes] = app(EntryReview::class)->validate($entry, ['person_id' => $lea->id], admin(twoFactor: true));

    expect(Candidature::query()->where('person_id', $lea->id)->count())->toBe(2)
        ->and($done->candidature_ids)->toHaveCount(1)
        ->and($notes)->toContain('Candidature déjà ouverte pour CAP Cuisine.');
});

it('rattaches without changing the person when the user may not update that record', function () {
    $meeting = imMeeting();
    $owner = admin();
    $lea = makePerson('Martin', ['first_name' => 'Léa', 'city' => 'Lyon', 'mobile' => null, 'responsible_user_id' => $owner->id, 'created_by' => $owner->id]);
    $entry = irEntry($meeting);
    $user = adUser([Permissions::CANDIDATURES_VIEW => null, Permissions::CANDIDATURES_UPDATE => null, CrmPermissions::FICHES_VIEW => AccessScope::Own, CrmPermissions::FICHES_UPDATE => AccessScope::Own]);

    expect(app(EntryReview::class)->preview($entry, $lea->id, $user)['can_update_person'])->toBeFalse();
    app(EntryReview::class)->validate($entry, ['person_id' => $lea->id, 'replace' => ['email']], $user);

    expect($lea->fresh()->mobile)->toBeNull()
        ->and(Candidature::query()->where('person_id', $lea->id)->count())->toBe(2);
});

it('refuses to validate twice and discards without any candidature', function () {
    $meeting = imMeeting();
    $entry = irEntry($meeting);
    $by = admin(twoFactor: true);
    app(EntryReview::class)->discard($entry, 'Envoyée deux fois', $by);

    expect($entry->fresh()->status)->toBe(InfoMeetingEntry::DISCARDED)
        ->and($entry->fresh()->discard_reason)->toBe('Envoyée deux fois')
        ->and($entry->fresh()->data)->not->toBeNull()
        ->and(Candidature::query()->count())->toBe(0);

    expect(fn () => app(EntryReview::class)->validate($entry->fresh(), ['person_id' => null], $by))
        ->toThrow(UserFacingHttpException::class);
});

it('validates at once the records without a similar person', function () {
    $meeting = imMeeting();
    makePerson('Durand', ['first_name' => 'Hugo', 'email' => 'hugo@example.test']);
    irEntry($meeting);
    irEntry($meeting, ['first_name' => 'Hugo', 'last_name' => 'Durand', 'email' => 'hugo@example.test']);

    $count = app(EntryReview::class)->validateAllWithoutSimilar($meeting, admin(twoFactor: true));

    expect($count)->toBe(1)
        ->and(InfoMeetingEntry::query()->where('status', InfoMeetingEntry::PENDING)->count())->toBe(1);
});

it('validates with a deactivated situation and a training removed from the catalogue', function () {
    $meeting = imMeeting();
    $entry = irEntry($meeting);
    irSituation()->update(['is_active' => false]);
    Training::query()->whereKey($meeting->trainingIds()[1])->first()->delete();

    ['entry' => $done, 'notes' => $notes] = app(EntryReview::class)->validate($entry, ['person_id' => null], admin(twoFactor: true));

    expect($done->candidature_ids)->toHaveCount(1)
        ->and($notes)->toContain('Formation retirée du catalogue : candidature non créée.')
        ->and(Person::query()->where('last_name', 'Martin')->sole()->professional_situation_id)->toBeNull();
});

it('lets a manager add a record, validated at once', function () {
    $meeting = imMeeting();
    $this->actingAs(admin(twoFactor: true));

    $this->post("/admissions/infos-collectives/{$meeting->id}/entries", [
        'first_name' => 'Amina', 'last_name' => 'Diallo', 'birth_date' => '1995-02-01', 'mobile' => '0700000000',
        'email' => 'amina@example.test', 'postal_code' => '69002', 'city' => 'Lyon',
        'professional_situation_id' => irSituation()->id,
        'education_level_id' => crmItem(ReferenceList::EducationLevel, 'Niveau 4 (baccalauréat)')->id,
        'training_ids' => [$meeting->trainingIds()[0]],
    ])->assertRedirect()->assertSessionHasNoErrors();

    $entry = InfoMeetingEntry::query()->sole();
    expect($entry->source)->toBe(InfoMeetingEntry::STAFF)
        ->and($entry->status)->toBe(InfoMeetingEntry::VALIDATED)
        ->and(Candidature::query()->count())->toBe(1);
});

it('lists the pending records on the meeting page and validates through the routes', function () {
    $meeting = imMeeting();
    $entry = irEntry($meeting);
    $this->actingAs(admin(twoFactor: true));

    $this->get("/admissions/infos-collectives/{$meeting->id}")->assertInertia(fn (Assert $p) => $p
        ->has('entries', 1)->where('entries.0.label', 'Léa Martin')->where('entries.0.status', 'pending'));
    $this->getJson("/admissions/infos-collectives/{$meeting->id}/entries/{$entry->id}/preview")->assertOk()->assertJsonCount(0, 'similar')->assertJsonPath('can_update_person', false);
    $this->post("/admissions/infos-collectives/{$meeting->id}/entries/{$entry->id}/validate", ['person_id' => null])->assertRedirect();
    expect($entry->fresh()->status)->toBe(InfoMeetingEntry::VALIDATED);

    $other = imMeeting();
    $this->post("/admissions/infos-collectives/{$other->id}/entries/{$entry->id}/discard")->assertNotFound();
});

it('hides the CRM values from a user who may not see that person and shows the typed record', function () {
    $meeting = imMeeting();
    $owner = admin();
    $lea = makePerson('Martin', ['first_name' => 'Léa', 'city' => 'Lyon', 'email' => 'secret@example.test', 'responsible_user_id' => $owner->id, 'created_by' => $owner->id]);
    $entry = irEntry($meeting);
    $user = adUser([Permissions::CANDIDATURES_VIEW => null, Permissions::CANDIDATURES_UPDATE => null, CrmPermissions::FICHES_VIEW => AccessScope::Own, CrmPermissions::FICHES_UPDATE => AccessScope::Own]);

    $preview = app(EntryReview::class)->preview($entry, $lea->id, $user);

    expect($preview['differences'])->toBe([])
        ->and(json_encode($preview))->not->toContain('secret@example.test')
        ->and($preview['entry']['email'])->toBe('lea.martin@example.test')
        ->and($preview['entry']['training_titles'])->toBe(['CAP Cuisine', 'CAP Pâtisserie']);
});

it('lets a manager correct a typo before validating', function () {
    $meeting = imMeeting();
    $entry = irEntry($meeting);
    $this->actingAs(admin(twoFactor: true));

    $this->put("/admissions/infos-collectives/{$meeting->id}/entries/{$entry->id}", [
        ...$entry->data, 'email' => 'lea.martin@example.fr',
    ])->assertRedirect()->assertSessionHasNoErrors();

    expect($entry->fresh()->data['email'])->toBe('lea.martin@example.fr')
        ->and($entry->fresh()->status)->toBe(InfoMeetingEntry::PENDING);
});

it('validates when the DAS was deactivated or a choice removed since the record arrived', function () {
    $field = CustomFieldDefinition::query()->create(['entity' => CustomFieldValues::ENTITY, 'label' => 'Créneau', 'type' => 'choice', 'options' => ['Matin', 'Soir'], 'position' => 1]);
    $meeting = imMeeting();
    $entry = irEntry($meeting, ['custom_values' => [$field->id => 'Soir']]);
    ReferenceItem::query()->whereKey($meeting->das_id)->update(['is_active' => false]);
    $field->update(['options' => ['Matin']]);

    ['entry' => $done] = app(EntryReview::class)->validate($entry, ['person_id' => null], admin(twoFactor: true));

    expect($done->candidature_ids)->toHaveCount(2)
        ->and(Candidature::query()->first()->custom_values)->not->toHaveKey($field->id);
});

it('shows the typed contact and the candidatures made per training on the meeting page', function () {
    $meeting = imMeeting();
    $entry = irEntry($meeting);
    $by = admin(twoFactor: true);
    $other = irEntry($meeting, ['first_name' => 'Hugo', 'last_name' => 'Durand', 'email' => 'hugo@example.test']);
    app(EntryReview::class)->validate($other, ['person_id' => null], $by);
    $this->actingAs($by);

    $this->get("/admissions/infos-collectives/{$meeting->id}")->assertInertia(fn (Assert $p) => $p
        ->where('entries.0.id', $entry->id)->where('entries.0.birth_date', '03/04/2001')->where('entries.0.mobile', '+33611223344')
        ->has('entries.1.candidature_links', 2)
        ->where('training_summary.0.title', 'CAP Cuisine')->where('training_summary.0.candidatures', 1));
});
