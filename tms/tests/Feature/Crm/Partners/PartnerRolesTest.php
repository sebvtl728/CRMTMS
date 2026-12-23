<?php

use App\Modules\Core\References\CapFormationReferenceSeeder;
use App\Modules\Core\References\ReferenceItem;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Crm\CrmServiceProvider;
use App\Modules\Crm\Organisations\Organisation;
use App\Modules\Crm\Partners\PartnerRoles;

beforeEach(function () {
    CrmServiceProvider::registerReferenceUsage();
    CapFormationReferenceSeeder::run(tenant());
});

function partnerType(string $code): ReferenceItem
{
    return ReferenceItem::query()->where('list', ReferenceList::OrganisationType)->where('code', $code)->firstOrFail();
}

it('flags the seeded partner roles', function () {
    expect(partnerType('sous-traitant')->meta)->toBe(['partner' => 'subcontractor'])
        ->and(partnerType('revendeur')->meta)->toBe(['partner' => 'reseller'])
        ->and(ReferenceItem::query()->where('list', ReferenceList::PartnerUnit)->orderBy('position')->pluck('label')->all())
        ->toBe(['Jour', 'Stagiaire', 'Forfait']);
});

it('lists organisations by partner kind', function () {
    $a = Organisation::create(['name' => 'Sous-traitant A']);
    $a->types()->attach(partnerType('sous-traitant')->id, ['tenant_id' => tenant()->id]);
    $b = Organisation::create(['name' => 'Revendeur B']);
    $b->types()->attach(partnerType('revendeur')->id, ['tenant_id' => tenant()->id]);
    $c = Organisation::create(['name' => 'Client C']);
    $c->types()->attach(partnerType('entreprise-cliente')->id, ['tenant_id' => tenant()->id]);

    expect(PartnerRoles::organisationIds('reseller'))->toBe([$b->id])
        ->and(PartnerRoles::organisationIds())->toEqualCanonicalizing([$a->id, $b->id])
        ->and(collect(PartnerRoles::options())->firstWhere('id', $a->id))->toBe(['id' => $a->id, 'name' => 'Sous-traitant A', 'kinds' => ['subcontractor']]);
});

it('saves the partner flag from the references screen', function () {
    $type = partnerType('co-traitant');
    $this->actingAs(admin(twoFactor: true));
    $this->put("/admin/references/organisation_type/{$type->id}", ['label' => 'Co-traitant', 'meta' => ['partner' => 'reseller']])->assertRedirect();
    expect($type->refresh()->meta)->toBe(['partner' => 'reseller']);
    $this->put("/admin/references/organisation_type/{$type->id}", ['label' => 'Co-traitant', 'meta' => ['partner' => '']])->assertRedirect();
    expect($type->refresh()->meta ?? [])->toBe([]);
});

it('adds the partner roles and units to existing organismes by migration', function () {
    partnerType('revendeur')->forceDelete();
    partnerType('sous-traitant')->update(['meta' => null]);
    ReferenceItem::query()->where('list', ReferenceList::PartnerUnit)->forceDelete();
    $migration = require database_path('migrations/2027_02_28_000061_add_partner_roles_to_organisation_types.php');
    $migration->up();

    expect(partnerType('revendeur')->meta)->toBe(['partner' => 'reseller'])
        ->and(partnerType('sous-traitant')->meta)->toBe(['partner' => 'subcontractor'])
        ->and(ReferenceItem::query()->where('list', ReferenceList::PartnerUnit)->count())->toBe(3);
});
