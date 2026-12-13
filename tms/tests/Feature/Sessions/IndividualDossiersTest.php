<?php

use App\Modules\Core\Companies\Company;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Crm\Organisations\Organisation;
use App\Modules\Crm\People\Person;
use App\Modules\Crm\Public\Funders;
use App\Modules\Sessions\Dossiers\Dossier;
use App\Modules\Sessions\Dossiers\IndividualDossiers;
use App\Modules\Sessions\Enrolments\Enrolment;
use App\Modules\Sessions\Enrolments\EnrolmentStatus;
use App\Modules\Sessions\Fundings\Funding;
use App\Modules\Sessions\Permissions;
use Illuminate\Validation\ValidationException;

require_once __DIR__.'/Support/lot2a.php';
require_once __DIR__.'/Support/planning.php';

/*
 * « Inscrire des particuliers » (spec 2026-12-13 § 1): from a session, one
 * dossier per person (contractant = the person, flagged « Particulier »),
 * her enrolment and, optionally, the funding of a funder - in one
 * transaction, all or nothing.
 */

beforeEach(function () {
    plSetUp();
    Company::query()->where('is_default', true)->exists() || Company::factory()->default()->create();
});

function idUser()
{
    return l2User([Permissions::SESSIONS_UPDATE => null, Permissions::DOSSIERS_UPDATE => null, Permissions::DOSSIERS_VIEW => null, Permissions::SESSIONS_VIEW => null]);
}

/** @return array<string, mixed> */
function idPayload(array $trainees, array $over = []): array
{
    return [
        'company_id' => Company::query()->where('is_default', true)->value('id'),
        'unit_price' => '2 400,00',
        'entered_on' => null,
        'funding' => null,
        'trainees' => $trainees,
        ...$over,
    ];
}

/** @return array<string, mixed> the errors of $fn */
function idErrors(Closure $fn): array
{
    try {
        $fn();
    } catch (ValidationException $e) {
        return $e->errors();
    }

    return [];
}

it('creates a particulier, a dossier and an enrolment per person, with the funding of a funder', function () {
    $session = l2Session(null, ['capacity' => 12]);
    $existing = makePerson('Martin', ['first_name' => 'Paul']);
    $already = makePerson('Leroy', ['first_name' => 'Anne', 'is_individual' => true]);
    $funder = Organisation::query()->create(['name' => 'France Travail Lyon']);
    $type = crmItem(ReferenceList::FundingType, 'France Travail');

    $result = app(IndividualDossiers::class)->create(idUser(), $session, idPayload([
        ['person_id' => $existing->id],
        ['person_id' => $already->id],
        ['new_person' => ['first_name' => 'Léa', 'last_name' => 'Durand', 'email' => 'lea.durand@example.test', 'ref' => 'n1']],
    ], ['funding' => ['funder_organisation_id' => $funder->id, 'funding_type_id' => $type->id, 'status' => 'requested']]));

    expect($result)->toBe(['dossiers' => 3, 'enrolled' => 3, 'waitlisted' => 0]);
    $lea = Person::query()->where('last_name', 'Durand')->sole();
    expect($lea->is_individual)->toBeTrue()
        ->and($lea->email)->toBe('lea.durand@example.test')
        ->and($existing->refresh()->is_individual)->toBeTrue();

    foreach ([$existing, $already, $lea] as $person) {
        $dossier = Dossier::query()->where('account_person_id', $person->id)->sole();
        $line = $dossier->lines()->sole();
        expect($dossier->account_organisation_id)->toBeNull()
            ->and($line->training_id)->toBe($session->training_id)
            ->and($line->unit_price)->toBe('2400.00')
            ->and($line->pricing_mode)->toBe('per_trainee');
        $enrolment = Enrolment::query()->where('dossier_id', $dossier->id)->sole();
        expect($enrolment->person_id)->toBe($person->id)
            ->and($enrolment->training_session_id)->toBe($session->id)
            ->and($enrolment->status)->toBe(EnrolmentStatus::Enrolled);
        $funding = Funding::query()->where('dossier_id', $dossier->id)->sole();
        expect($funding->funder_organisation_id)->toBe($funder->id)
            ->and($funding->funding_type_id)->toBe($type->id)
            ->and($funding->amount)->toBe('2400.00')
            ->and($funding->status->value)->toBe('requested')
            ->and($funding->pays_directly)->toBeTrue();
    }
});

it('writes nothing when one person is refused, the errors per trainee', function () {
    $session = l2Session(null, ['capacity' => 12]);
    $paul = makePerson('Martin', ['first_name' => 'Paul']);

    $errors = idErrors(fn () => app(IndividualDossiers::class)->create(idUser(), $session, idPayload([
        ['person_id' => $paul->id],
        ['new_person' => ['first_name' => 'Léa', 'last_name' => '', 'ref' => 'n1']],
        ['person_id' => $paul->id],
    ])));

    expect($errors)->toHaveKey('trainees.1.new_person.last_name')
        ->and($errors)->toHaveKey('trainees.2')
        ->and(Dossier::query()->count())->toBe(0)
        ->and(Enrolment::query()->count())->toBe(0)
        ->and(Person::query()->where('first_name', 'Léa')->exists())->toBeFalse()
        ->and($paul->refresh()->is_individual)->toBeFalse();
});

it('refuses a similar person unless « Créer quand même »', function () {
    $session = l2Session();
    makePerson('Durand', ['first_name' => 'Léa', 'email' => 'lea@example.test']);
    $new = ['new_person' => ['first_name' => 'Léa', 'last_name' => 'Durand', 'email' => 'lea@example.test', 'ref' => 'n1']];

    expect(idErrors(fn () => app(IndividualDossiers::class)->create(idUser(), $session, idPayload([$new]))))->toHaveKey('trainees.0');

    $new['new_person']['confirm_duplicate'] = true;
    app(IndividualDossiers::class)->create(idUser(), $session, idPayload([$new]));
    expect(Person::query()->where('last_name', 'Durand')->count())->toBe(2);
});

it('puts the extras of a full inter session on the waiting list', function () {
    $session = l2Session(null, ['capacity' => 1]);

    $result = app(IndividualDossiers::class)->create(idUser(), $session, idPayload([
        ['person_id' => makePerson('Martin')->id],
        ['person_id' => makePerson('Leroy')->id],
    ]));

    expect($result)->toBe(['dossiers' => 2, 'enrolled' => 1, 'waitlisted' => 1]);
});

it('checks the batch: price, list, funding', function () {
    $session = l2Session();

    expect(idErrors(fn () => app(IndividualDossiers::class)->create(idUser(), $session, idPayload([]))))->toHaveKey('trainees')
        ->and(idErrors(fn () => app(IndividualDossiers::class)->create(idUser(), $session, idPayload([['person_id' => makePerson('A')->id]], ['unit_price' => 'abc']))))->toHaveKey('unit_price')
        ->and(idErrors(fn () => app(IndividualDossiers::class)->create(idUser(), $session, idPayload([['person_id' => makePerson('B')->id]], ['funding' => ['funder_organisation_id' => null, 'funding_type_id' => null, 'status' => 'requested']]))))->toHaveKey('funding.funding_type_id')
        ->and(Dossier::query()->count())->toBe(0);
});

it('serves the session route with both rights only', function () {
    $session = l2Session();
    $payload = idPayload([['person_id' => makePerson('Martin')->id]]);

    $this->actingAs(l2User([Permissions::SESSIONS_UPDATE => null, Permissions::SESSIONS_VIEW => null]))
        ->post(route('sessions.individual-dossiers', $session), $payload)->assertForbidden();

    $this->actingAs(idUser())->post(route('sessions.individual-dossiers', $session), $payload)
        ->assertRedirect()->assertSessionHas('status', '1 dossier créé, 1 stagiaire inscrit.');
    expect(Dossier::query()->count())->toBe(1);
});

it('offers the dialog on the session page: price of a particulier, companies, funders', function () {
    $training = l2Training();
    $training->forceFill(['price_individual' => '1850.00', 'price_company' => '2100.00'])->save();
    $session = l2Session($training);
    $funder = app(Funders::class)->ensure('France Travail Lyon', Funders::PUBLIC);

    $this->actingAs(idUser())->get(route('sessions.show', $session))->assertInertia(fn ($page) => $page
        ->where('individuals.unit_price', '1 850,00')
        ->where('individuals.funding_status', 'requested')
        ->where('individuals.funders.0.value', $funder['id'])
        ->has('individuals.companies', 1)
        ->has('individuals.funding_types'));

    // Without the right on dossiers: no dialog.
    $this->actingAs(l2User([Permissions::SESSIONS_UPDATE => null, Permissions::SESSIONS_VIEW => null]))->get(route('sessions.show', $session))
        ->assertInertia(fn ($page) => $page->where('individuals', null));
});
