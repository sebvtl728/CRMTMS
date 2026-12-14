<?php

use App\Modules\Core\References\CapFormationReferenceSeeder;
use App\Modules\Core\References\ReferenceItem;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Core\References\ReferenceUsage;
use App\Modules\Core\References\RegionLists;

afterEach(fn () => ReferenceUsage::flush());

function regionItem(string $list, string $key): ReferenceItem
{
    return ReferenceItem::query()->where('list', $list)->where('code', 'r'.$key)->sole();
}

it('cleans the labels of the XLS', function () {
    expect(RegionLists::clean("4 - demandeur d'emploi (hors longue durée)"))->toBe("demandeur d'emploi (hors longue durée)")
        ->and(RegionLists::clean('- - Salariés'))->toBe('Salariés')
        ->and(RegionLists::clean("3 - 2de, 1ère de l\\'enseignement général ou 2e année de CAP ou BEP', '2de, 1ère de l\\'enseignement général'"))
        ->toBe("2de, 1ère de l'enseignement général ou 2e année de CAP ou BEP")
        ->and(RegionLists::clean('Niveau 4 : Bac'))->toBe('Niveau 4 : Bac');
});

it('loads every list', function () {
    $counts = array_map('count', RegionLists::items());

    expect($counts)->toBe([
        'region_street_extension' => 4, 'region_street_type' => 62, 'region_general_objective' => 10,
        'region_professional_situation' => 12, 'region_boe' => 4, 'region_school_level' => 10, 'region_last_class' => 7,
        'region_certification' => 71, 'region_socio_category' => 9, 'region_contract_type' => 10,
        'region_contract_duration' => 5, 'region_professional_domain' => 22, 'region_public_category' => 1,
        'region_remuneration_type' => 4, 'region_social_protection' => 2, 'region_prescriber_type' => 15,
    ]);
    foreach (array_keys($counts) as $list) {
        expect(ReferenceList::from($list)->isRegion())->toBeTrue();
    }
    expect(ReferenceList::Das->isRegion())->toBeFalse()
        ->and(ReferenceList::OrganisationType->hasPrescriber())->toBeTrue();
});

it('seeds an organisme once', function () {
    CapFormationReferenceSeeder::run(tenant());
    CapFormationReferenceSeeder::run(tenant());

    $salaries = regionItem('region_professional_situation', '2');
    $salarie = ReferenceItem::query()->where('list', ReferenceList::ProfessionalSituation)->where('code', 'salarie')->sole();
    expect($salaries->label)->toBe('Salariés')
        ->and($salaries->meta['region_key'])->toBe('2')
        ->and($salaries->meta['proposed_from'])->toBe([$salarie->id])
        ->and(ReferenceItem::query()->where('list', 'region_street_type')->count())->toBe(62);

    $prescripteur = ReferenceItem::query()->where('list', ReferenceList::OrganisationType)->where('code', 'prescripteur')->sole();
    expect($prescripteur->meta['prescriber'] ?? null)->toBeTrue();
});

it('keeps a renamed value', function () {
    CapFormationReferenceSeeder::run(tenant());
    regionItem('region_boe', '1')->update(['label' => 'Oui (BOE)']);

    CapFormationReferenceSeeder::run(tenant());

    expect(regionItem('region_boe', '1')->label)->toBe('Oui (BOE)');
});

it('edits the region key', function () {
    CapFormationReferenceSeeder::run(tenant());
    $this->actingAs(admin(twoFactor: true));
    $rue = regionItem('region_street_type', RegionLists::items()['region_street_type'][0]['key']);

    $this->putJson("/admin/references/region_street_type/{$rue->id}", ['label' => $rue->label, 'meta' => ['region_key' => '99']])->assertRedirect();
    expect($rue->fresh()->meta['region_key'])->toBe('99');

    $this->putJson("/admin/references/region_street_type/{$rue->id}", ['label' => $rue->label, 'meta' => ['region_key' => '9 9']])
        ->assertJsonValidationErrors('meta.region_key');
    $this->putJson("/admin/references/region_street_type/{$rue->id}", ['label' => 'Rue'])->assertRedirect();
    expect($rue->fresh()->meta['region_key'])->toBe('99');
});

it('flags a prescriber organisation type from the admin', function () {
    CapFormationReferenceSeeder::run(tenant());
    $this->actingAs(admin(twoFactor: true));
    $type = ReferenceItem::query()->where('list', ReferenceList::OrganisationType)->where('code', 'opco')->sole();

    $this->putJson("/admin/references/organisation_type/{$type->id}", ['label' => $type->label, 'meta' => ['prescriber' => true]])->assertRedirect();

    expect($type->fresh()->meta['prescriber'])->toBeTrue();
});

it('seeds an existing organisme through the migration', function () {
    CapFormationReferenceSeeder::run(tenant());
    ReferenceItem::query()->where('list', 'like', 'region_%')->forceDelete();

    (require database_path('migrations/2027_02_21_000001_seed_region_references.php'))->up();

    expect(ReferenceItem::query()->where('list', 'region_certification')->count())->toBe(71)
        ->and(regionItem('region_school_level', '6')->meta['proposed_from'])->toHaveCount(1);
});
