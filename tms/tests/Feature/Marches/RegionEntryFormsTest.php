<?php

use App\Modules\Core\References\ReferenceItem;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Crm\Organisations\Organisation;
use App\Modules\Crm\People\Person;
use App\Modules\Crm\Public\FicheLinks;
use App\Modules\Marches\Commitments\CommitmentFundingLink;
use App\Modules\Marches\Links\FundingLinks;
use App\Modules\Marches\Region\RegionEnrolments;
use App\Modules\Marches\Region\RegionEntryForm;
use App\Modules\Marches\Region\RegionEntryForms;
use App\Modules\Marches\Region\RegionKeys;
use App\Modules\Marches\Region\RegionPrescriberCode;
use App\Modules\Sessions\Public\EntryFacts;
use App\Modules\Sessions\Public\Prescriptions;
use Illuminate\Validation\ValidationException;

require_once __DIR__.'/Support/region.php';

beforeEach(fn () => rgSetUp());
afterEach(fn () => rgTearDown());

/** The Région enrolment of $e, as RegionEnrolments gives it. */
function reOf(string $dossierId, string $enrolmentId): array
{
    $found = RegionEnrolments::find($dossierId, $enrolmentId);
    expect($found)->not->toBeNull();

    return $found;
}

it('finds the enrolments of Région lots that hold a place only', function () {
    [, $lot, , $e] = rgFunded([rgPerson('Inscrit'), rgPerson('Confirmé'), rgPerson('Abandon'), rgPerson('Attente'), rgPerson('Annulé')]);
    rgState($e[1], 'confirmed');
    rgState($e[2], 'abandoned');
    rgState($e[3], 'waitlisted');
    rgState($e[4], 'cancelled');
    [, $other] = rgFunded([rgPerson('Hors Région')], ['region_export' => false]);

    $found = RegionEnrolments::forLots([$lot->id, $other->id]);

    expect(array_keys($found))->toBe([$lot->id])
        ->and(array_keys($found[$lot->id]))->toEqualCanonicalizing([$e[0]->id, $e[1]->id, $e[2]->id])
        ->and($found[$lot->id][$e[0]->id])->toMatchArray(['lot_id' => $lot->id, 'commitment_id' => $lot->commitment_id, 'dossier_id' => $e[0]->dossier_id, 'person_id' => $e[0]->person_id, 'status' => 'enrolled'])
        ->and(array_column(RegionEnrolments::ofDossier($e[0]->dossier_id), 'person_id'))->toEqualCanonicalizing([$e[0]->person_id, $e[1]->person_id, $e[2]->person_id])
        ->and(RegionEnrolments::find($e[0]->dossier_id, $e[3]->id))->toBeNull();
});

it('opens one form per enrolment with the proposals of the person, the lot and the candidature', function () {
    $person = rgPerson('Martin', ['address_line1' => '12 bis rue de la Paix', 'address_line2' => 'Bât. C', 'postal_code' => '44000', 'city' => 'Nantes',
        'professional_situation_id' => crmItem(ReferenceList::ProfessionalSituation, 'Salarié')->id]);
    $objective = rgItem(ReferenceList::RegionGeneralObjective, '5');
    [, , , [$e]] = rgFunded([$person], lot: ['region_general_objective_id' => $objective->id]);
    EntryFacts::register(fn (array $ids) => [$e->dossier_id => ['person_id' => $person->id, 'france_travail_id' => '1234567A', 'rqth' => true, 'nir' => null]]);

    $form = RegionEntryForms::open(reOf($e->dossier_id, $e->id));
    expect(RegionEntryForms::open(reOf($e->dossier_id, $e->id))->id)->toBe($form->id)
        ->and(RegionEntryForm::query()->count())->toBe(1)
        ->and($form->only(['street_number', 'street_label', 'address_complement', 'postal_code', 'insee_code', 'city', 'france_travail_regional_id', 'saved_at']))
        ->toBe(['street_number' => '12', 'street_label' => 'de la Paix', 'address_complement' => 'Bât. C', 'postal_code' => '44000', 'insee_code' => '44109', 'city' => 'NANTES', 'france_travail_regional_id' => '1234567A', 'saved_at' => null])
        ->and($form->street_extension_id)->toBe(rgItem(ReferenceList::RegionStreetExtension, '2')->id)
        ->and($form->street_type_id)->toBe(rgItem(ReferenceList::RegionStreetType, '17')->id)
        ->and($form->professional_situation_id)->toBe(rgItem(ReferenceList::RegionProfessionalSituation, '2')->id)
        ->and($form->general_objective_id)->toBe($objective->id)
        ->and($form->public_category_id)->toBe(rgItem(ReferenceList::RegionPublicCategory, RegionKeys::DEFAULT_PUBLIC_CATEGORY)->id)
        ->and($form->boe_id)->toBe(rgItem(ReferenceList::RegionBoe, RegionKeys::BOE_YES)->id)
        ->and($form->france_travail_registered)->toBeNull();

    // The form keeps its copy when the person changes.
    $person->update(['postal_code' => '83400', 'address_line1' => '1 rue Neuve']);
    $again = RegionEntryForms::open(reOf($e->dossier_id, $e->id));
    expect($again->postal_code)->toBe('44000')->and($again->street_label)->toBe('de la Paix');
});

it('proposes the situation at entry of the candidature', function () {
    $person = rgPerson('Martin');
    [, , , [$e]] = rgFunded([$person]);
    $domain = ReferenceItem::query()->where('list', ReferenceList::RegionProfessionalDomain->value)->orderBy('position')->firstOrFail();
    EntryFacts::register(fn (array $ids) => [$e->dossier_id => ['person_id' => $person->id, 'france_travail_id' => null, 'rqth' => false, 'nir' => null,
        'situation' => ['france_travail_registered' => true, 'france_travail_registered_on' => '2026-06-01', 'rsa_beneficiary' => false,
            'last_class_year' => 2018, 'last_job_title' => 'Commis', 'professional_domain_id' => $domain->id]]]);

    $form = RegionEntryForms::open(reOf($e->dossier_id, $e->id));

    expect($form->france_travail_registered)->toBeTrue()
        ->and($form->france_travail_registered_on->toDateString())->toBe('2026-06-01')
        ->and($form->rsa_beneficiary)->toBeFalse()
        ->and($form->are_beneficiary)->toBeNull()
        ->and($form->last_class_year)->toBe(2018)
        ->and($form->last_job_title)->toBe('Commis')
        ->and($form->professional_domain_id)->toBe($domain->id)
        ->and($form->saved_at)->toBeNull();
});

it('proposes the INSEE code of a postal code with one commune only, and the city of the person among several names', function () {
    [, , , $e] = rgFunded([rgPerson('Hyères', ['postal_code' => '83400', 'city' => 'Giens']), rgPerson('Savoie', ['postal_code' => '73000']), rgPerson('Sans', ['postal_code' => '83400'])]);

    $giens = RegionEntryForms::open(reOf($e[0]->dossier_id, $e[0]->id));
    $savoie = RegionEntryForms::open(reOf($e[1]->dossier_id, $e[1]->id));
    $sans = RegionEntryForms::open(reOf($e[2]->dossier_id, $e[2]->id));

    expect([$giens->insee_code, $giens->city])->toBe(['83069', 'GIENS'])
        ->and([$savoie->insee_code, $savoie->city])->toBe([null, null])
        ->and([$sans->insee_code, $sans->city])->toBe(['83069', null]);
});

it('saves the keys sent only, values of their own list, and the sensitive ones with the right only', function () {
    $person = rgPerson('Martin', ['postal_code' => '44000']);
    [, , , [$e]] = rgFunded([$person]);
    $form = RegionEntryForms::open(reOf($e->dossier_id, $e->id));
    $boe = rgItem(ReferenceList::RegionBoe, '2');

    $form = RegionEntryForms::save($form, ['france_travail_registered' => true, 'street_label' => 'des Lilas', 'boe_id' => $boe->id, 'nir' => '185057800608491'], admin(), false, false);
    expect($form->france_travail_registered)->toBeTrue()
        ->and($form->street_label)->toBe('des Lilas')
        ->and($form->postal_code)->toBe('44000')
        ->and($form->are_beneficiary)->toBeNull()
        ->and($form->boe_id)->toBeNull()
        ->and($form->saved_at)->not->toBeNull()
        ->and(Person::query()->find($person->id)->nir)->toBeNull();

    $form = RegionEntryForms::save($form, ['boe_id' => $boe->id, 'nir' => '185057800608491', 'birth_name' => 'Durand'], admin(), true, true);
    expect($form->boe_id)->toBe($boe->id)
        ->and(Person::query()->find($person->id)->nir)->toBe('1850578006084')
        ->and(Person::query()->find($person->id)->birth_name)->toBe('Durand');

    expect(fn () => RegionEntryForms::save($form, ['socio_category_id' => $boe->id], admin(), true, true))->toThrow(ValidationException::class);
});

it('checks the city against the postal and INSEE codes', function () {
    [, , , [$e]] = rgFunded([rgPerson('Martin')]);
    $form = RegionEntryForms::open(reOf($e->dossier_id, $e->id));

    expect(fn () => RegionEntryForms::save($form, ['postal_code' => '44000', 'insee_code' => '44109', 'city' => 'RENNES'], admin(), false, false))
        ->toThrow(ValidationException::class, 'Cette ville ne correspond pas au code postal et au code INSEE.');
    expect(RegionEntryForms::save($form, ['postal_code' => '44000', 'insee_code' => '44109', 'city' => 'nantes'], admin(), false, false)->city)->toBe('NANTES');
});

it('creates the Région code of the prescriber only when it has none', function () {
    [, , , [$e]] = rgFunded([rgPerson('Martin')]);
    $ft = Organisation::query()->create(['name' => 'France Travail Nantes']);
    Prescriptions::register(fn (array $ids) => [$e->dossier_id => ['person_id' => $e->person_id, 'prescriber_id' => $ft->id, 'prescriber_label' => 'France Travail Nantes', 'number' => null, 'prescribed_on' => null]]);
    $form = RegionEntryForms::open(reOf($e->dossier_id, $e->id));
    $type = rgItem(ReferenceList::RegionPrescriberType, '3');

    RegionEntryForms::save($form, ['prescriber' => ['prescriber_type_id' => $type->id, 'department' => '44', 'region_key' => '120']], admin(), false, false);
    expect(RegionPrescriberCode::query()->where('organisation_id', $ft->id)->first()?->only(['department', 'region_key']))->toBe(['department' => '44', 'region_key' => '120']);

    RegionEntryForms::save($form, ['prescriber' => ['prescriber_type_id' => $type->id, 'department' => '85', 'region_key' => '999']], admin(), false, false);
    expect(RegionPrescriberCode::query()->where('organisation_id', $ft->id)->value('department'))->toBe('44');
});

it('keeps the form of an enrolment taken out of the lot', function () {
    [, , , [$e]] = rgFunded([rgPerson('Martin')]);
    RegionEntryForms::open(reOf($e->dossier_id, $e->id));
    $fundingId = CommitmentFundingLink::query()->value('funding_id');

    app(FundingLinks::class)->detach((string) $fundingId, admin());

    expect(RegionEnrolments::find($e->dossier_id, $e->id))->toBeNull()
        ->and(RegionEntryForm::query()->where('enrolment_id', $e->id)->exists())->toBeTrue();
});

it('deletes the forms of an anonymised person, follows a merge and exports without the NIR', function () {
    $person = rgPerson('Martin');
    [, , , [$e]] = rgFunded([$person]);
    $form = RegionEntryForms::open(reOf($e->dossier_id, $e->id));
    RegionEntryForms::save($form, ['street_label' => 'des Lilas', 'nir' => '185057800608491', 'socio_category_id' => rgItem(ReferenceList::RegionSocioCategory, '1')->id], admin(), true, true);

    $export = FicheLinks::export($person->id);
    expect($export)->toHaveKey('region_fiches')
        ->and($export['region_fiches'][0]['street_label'])->toBe('des Lilas')
        ->and(json_encode($export))->not->toContain('1850578006084');

    $keep = rgPerson('Gardé');
    FicheLinks::merge('person', $keep->id, $person->id);
    expect($form->fresh()->person_id)->toBe($keep->id);

    FicheLinks::anonymise([$keep->id]);
    expect(RegionEntryForm::query()->count())->toBe(0);
});
