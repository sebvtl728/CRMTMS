<?php

use App\Modules\Core\References\ReferenceItem;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Crm\Organisations\Organisation;
use App\Modules\Crm\Public\Fiches;
use App\Modules\Marches\Blocks\PrescriberCodeBlock;
use App\Modules\Marches\Region\PrescriberCodes;
use App\Modules\Marches\Region\RegionPrescriberCode;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

require_once __DIR__.'/Support/marches.php';

beforeEach(function () {
    mkSetUp();
});

function ppType(int $i = 0): ReferenceItem
{
    return ReferenceItem::query()->where('list', ReferenceList::RegionPrescriberType)->orderBy('position')->skip($i)->firstOrFail();
}

function ppOrganisation(string $name = 'Mission locale Nantes', bool $prescriber = true, string $postalCode = '44000'): Organisation
{
    $org = Organisation::query()->create(['name' => $name, 'postal_code' => $postalCode]);
    if ($prescriber) {
        $org->types()->attach(crmItem(ReferenceList::OrganisationType, 'Prescripteur')->id, ['tenant_id' => tenant()->id]);
    }

    return $org;
}

function ppErrors(callable $fn): array
{
    try {
        $fn();
    } catch (ValidationException $e) {
        return $e->errors();
    }

    return [];
}

it('saves one code per organisation', function () {
    $org = ppOrganisation();

    app(PrescriberCodes::class)->save($org->id, ['prescriber_type_id' => ppType()->id, 'department' => '44', 'region_key' => '12'], admin());
    app(PrescriberCodes::class)->save($org->id, ['prescriber_type_id' => ppType(1)->id, 'department' => '2A', 'region_key' => null], admin());

    expect(RegionPrescriberCode::query()->count())->toBe(1)
        ->and(app(PrescriberCodes::class)->forOrganisations([$org->id]))
        ->toBe([$org->id => ['prescriber_type_id' => ppType(1)->id, 'department' => '2A', 'region_key' => null]]);
});

it('validates the code', function () {
    $org = ppOrganisation();
    $codes = app(PrescriberCodes::class);

    expect(ppErrors(fn () => $codes->save($org->id, ['prescriber_type_id' => ppType()->id, 'department' => '4'], admin()))['department'][0])
        ->toBe('Département sur 2 caractères (ex. 44).')
        ->and(ppErrors(fn () => $codes->save($org->id, ['prescriber_type_id' => crmItem(ReferenceList::Das, 'Hôtellerie-restauration')->id], admin())))
        ->toHaveKey('prescriber_type_id')
        ->and(ppErrors(fn () => $codes->save($org->id, ['department' => '44'], admin())))->toHaveKey('prescriber_type_id')
        ->and(ppErrors(fn () => $codes->save($org->id, ['prescriber_type_id' => ppType()->id, 'region_key' => str_repeat('1', 21)], admin())))->toHaveKey('region_key');
});

it('proposes the department of the postal code', function () {
    expect(PrescriberCodes::proposedDepartment('44000'))->toBe('44')
        ->and(PrescriberCodes::proposedDepartment('20000'))->toBeNull()
        ->and(PrescriberCodes::proposedDepartment('97400'))->toBeNull()
        ->and(PrescriberCodes::proposedDepartment(null))->toBeNull();
});

it('shows the Région block to a prescriber or an organisation with a code', function () {
    $prescriber = ppOrganisation();
    $other = ppOrganisation('Hôtel du Lac', prescriber: false);

    $block = PrescriberCodeBlock::for($prescriber->id, admin());
    expect($block['title'])->toBe('Région')
        ->and($block['action']['href'])->toBe("/marches/prescribers/{$prescriber->id}")
        ->and(PrescriberCodeBlock::for($other->id, admin()))->toBeNull()
        ->and(PrescriberCodeBlock::for($prescriber->id, chargeRelations()))->toBeNull();

    app(PrescriberCodes::class)->save($other->id, ['prescriber_type_id' => ppType()->id, 'department' => '44', 'region_key' => '7'], admin());
    expect(PrescriberCodeBlock::for($other->id, admin())['rows'][0]['title'])->toContain('44')->toContain('7');
});

it('edits the code from its page with marches.manage', function () {
    $org = ppOrganisation();

    $this->actingAs(admin(twoFactor: true))->get("/marches/prescribers/{$org->id}")->assertOk()
        ->assertInertia(fn ($p) => $p->component('marches/prescriber')->where('proposed_department', '44'));
    $this->put("/marches/prescribers/{$org->id}", ['prescriber_type_id' => ppType()->id, 'department' => '44', 'region_key' => '3'])->assertRedirect();
    expect(RegionPrescriberCode::query()->where('organisation_id', $org->id)->value('region_key'))->toBe('3');

    $this->get('/marches/prescribers/'.str_repeat('0', 8).'-0000-7000-8000-000000000000')->assertNotFound();
    $this->actingAs(assistant(twoFactor: true))->get("/marches/prescribers/{$org->id}")->assertForbidden();
    $this->put("/marches/prescribers/{$org->id}", ['prescriber_type_id' => ppType()->id])->assertForbidden();
});

it('reads the prescriber facts in a bounded number of queries', function () {
    $orgs = collect(range(1, 6))->map(fn ($i) => ppOrganisation("Org {$i}", $i % 2 === 0))->pluck('id')->all();

    DB::enableQueryLog();
    app(Fiches::class)->prescriberFacts(array_slice($orgs, 0, 2));
    $two = count(DB::getQueryLog());
    DB::flushQueryLog();
    $facts = app(Fiches::class)->prescriberFacts($orgs);

    expect(count(DB::getQueryLog()))->toBe($two)->toBeLessThanOrEqual(2)
        ->and($facts[$orgs[1]])->toBe(['postal_code' => '44000', 'prescriber' => true])
        ->and($facts[$orgs[0]]['prescriber'])->toBeFalse();
});
