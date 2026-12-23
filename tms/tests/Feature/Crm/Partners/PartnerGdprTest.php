<?php

use App\Modules\Core\References\CapFormationReferenceSeeder;
use App\Modules\Crm\CrmServiceProvider;
use App\Modules\Crm\Organisations\Organisation;
use App\Modules\Crm\Partners\PartnerSale;
use App\Modules\Crm\People\Person;
use App\Modules\Crm\Public\FicheLinks;

beforeEach(function () {
    CrmServiceProvider::registerReferenceUsage();
    CapFormationReferenceSeeder::run(tenant());
});

it('clears the notes of the sales of an anonymised person', function () {
    $person = Person::create(['first_name' => 'Ana', 'last_name' => 'Durand']);
    $sale = partnerSale(partnerOffer(), ['organisation_id' => null, 'person_id' => $person->id, 'notes' => 'Allergique au gluten']);
    FicheLinks::anonymise([$person->id]);
    expect($sale->fresh()->notes)->toBeNull()->and($sale->fresh()->person_id)->toBe($person->id);
});

it('moves the sales and offers of a merged entreprise', function () {
    $keep = Organisation::create(['name' => 'Gardée']);
    $drop = partnerOrganisation('Absorbée', 'subcontractor');
    $offer = partnerOffer(['organisation_id' => $drop->id]);
    $sale = partnerSale($offer, ['organisation_id' => $drop->id]);
    FicheLinks::merge('organisation', $keep->id, $drop->id);
    expect($offer->fresh()->organisation_id)->toBe($keep->id)->and(PartnerSale::find($sale->id)->organisation_id)->toBe($keep->id);
});

it('moves the sales of a merged person', function () {
    $keep = Person::create(['first_name' => 'A', 'last_name' => 'Un']);
    $drop = Person::create(['first_name' => 'A', 'last_name' => 'Deux']);
    $sale = partnerSale(partnerOffer(), ['organisation_id' => null, 'person_id' => $drop->id]);
    FicheLinks::merge('person', $keep->id, $drop->id);
    expect($sale->fresh()->person_id)->toBe($keep->id);
});
