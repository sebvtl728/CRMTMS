<?php

use App\Modules\Core\References\CapFormationReferenceSeeder;
use App\Modules\Core\References\ReferenceItem;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Crm\CrmServiceProvider;
use App\Modules\Crm\Organisations\Organisation;
use App\Modules\Crm\Organisations\OrganisationListQuery;
use App\Modules\Crm\Search\SavedFilter;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    CrmServiceProvider::registerReferenceUsage();
    CapFormationReferenceSeeder::run(tenant());
});

/** @param array<string, mixed> $attributes */
function colOrg(string $name, array $attributes = []): Organisation
{
    return Organisation::query()->create(['name' => $name, ...$attributes]);
}

/** @return list<string> */
function colNames(mixed $test, string $query): array
{
    return collect($test->actingAs(chargeRelations())->get('/crm/organisations'.$query)->original->getData()['page']['props']['organisations']['data'])->pluck('name')->all();
}

it('reads the column filters: text trimmed, dates checked, ids checked, junk ignored', function () {
    $f = OrganisationListQuery::filters([
        'city' => '  Lyon ', 'postal_code' => ['69'], 'company_size' => 'pas-un-id',
        'created_from' => '2026-02-30', 'created_to' => '2026-03-01', 'last_contact_from' => 'hier',
    ], chargeRelations());

    expect($f['city'])->toBe('Lyon')
        ->and($f['postal_code'])->toBe('')
        ->and($f['company_size'])->toBeNull()
        ->and($f['created_from'])->toBeNull()
        ->and($f['created_to'])->toBe('2026-03-01')
        ->and($f['last_contact_from'])->toBeNull()
        ->and($f['email'])->toBe('');
});

it('filters by « contains » on text columns, case-insensitive, wildcards taken literally', function () {
    colOrg('A', ['city' => 'Lyon 3e', 'email' => 'contact@acme.fr', 'address_line1' => '1 rue des Lilas']);
    colOrg('B', ['city' => 'Villeurbanne', 'email' => 'info@exemple.com', 'address_line2' => 'Bâtiment LILAS']);
    colOrg('C', ['city' => 'Paris', 'website' => 'https://50%remise.fr', 'idcc' => '1979', 'country' => 'FR', 'phone' => '04 78 00 00 00']);

    expect(colNames($this, '?city=lyon'))->toBe(['A'])
        ->and(colNames($this, '?email=ACME'))->toBe(['A'])
        ->and(colNames($this, '?address=lilas'))->toBe(['A', 'B'])
        ->and(colNames($this, '?website=50%25'))->toBe(['C'])
        ->and(colNames($this, '?website=%25'))->toBe(['C'])
        ->and(colNames($this, '?city=_'))->toBe([])
        ->and(colNames($this, '?idcc=197&country=fr&phone=04%2078'))->toBe(['C']);
});

it('filters the postal code by prefix (a whole department)', function () {
    colOrg('Lyon', ['postal_code' => '69003']);
    colOrg('Villeurbanne', ['postal_code' => '69100']);
    colOrg('Ain', ['postal_code' => '01690']);

    expect(colNames($this, '?postal_code=69'))->toBe(['Lyon', 'Villeurbanne'])
        ->and(colNames($this, '?postal_code=690'))->toBe(['Lyon'])
        ->and(colNames($this, '?postal_code=%25'))->toBe([]);
});

it('filters the referential columns by the id of the value', function () {
    $size = ReferenceItem::query()->where('list', ReferenceList::CompanySize->value)->orderBy('position')->firstOrFail();
    $other = ReferenceItem::query()->where('list', ReferenceList::CompanySize->value)->whereKeyNot($size->id)->firstOrFail();
    colOrg('Petite', ['company_size_id' => $size->id]);
    colOrg('Autre', ['company_size_id' => $other->id]);
    colOrg('Sans');

    expect(colNames($this, '?company_size='.$size->id))->toBe(['Petite']);
});

it('filters the dates by Paris days, both bounds included', function () {
    $a = colOrg('Janvier');
    $b = colOrg('Février');
    DB::table('organisations')->where('id', $a->id)->update(['created_at' => '2026-01-31 23:30:00', 'last_contact_at' => '2026-03-10 08:00:00+01']);
    DB::table('organisations')->where('id', $b->id)->update(['created_at' => '2026-02-01 00:10:00', 'last_contact_at' => null]);

    expect(colNames($this, '?created_from=2026-02-01'))->toBe(['Février'])
        ->and(colNames($this, '?created_to=2026-01-31'))->toBe(['Janvier'])
        ->and(colNames($this, '?created_from=2026-01-31&created_to=2026-02-01'))->toBe(['Février', 'Janvier'])
        ->and(colNames($this, '?last_contact_from=2026-03-10&last_contact_to=2026-03-10'))->toBe(['Janvier']);
});

it('keeps the visibility scope and the column filters in the props', function () {
    colOrg('Visible', ['city' => 'Lyon']);

    $props = $this->actingAs(chargeRelations())->get('/crm/organisations?city=Lyon&created_from=2026-01-01')->original->getData()['page']['props'];

    expect($props['filters']['city'])->toBe('Lyon')
        ->and($props['filters']['created_from'])->toBe('2026-01-01')
        ->and($props['options'])->toHaveKeys(['legal_form', 'establishment_type', 'company_size']);
});

it('saves the column filters in a saved filter', function () {
    $user = chargeRelations();

    $this->actingAs($user)->postJson('/crm/saved-filters', [
        'resource' => 'organisations', 'name' => 'Lyonnaises', 'is_shared' => false,
        'filters' => ['city' => 'Lyon', 'postal_code' => '69', 'created_from' => '2026-01-01'],
        'columns' => ['name', 'city', 'postal_code', 'created_at'],
    ])->assertCreated();

    expect(SavedFilter::query()->where('name', 'Lyonnaises')->firstOrFail()->filters)
        ->toMatchArray(['city' => 'Lyon', 'postal_code' => '69', 'created_from' => '2026-01-01']);
});

it('exports the same fiches as the filtered list', function () {
    colOrg('Lyon', ['city' => 'Lyon']);
    colOrg('Paris', ['city' => 'Paris']);

    $ids = OrganisationListQuery::build(OrganisationListQuery::filters(['city' => 'lyon'], chargeRelations()), chargeRelations())->pluck('name')->all();

    expect($ids)->toBe(['Lyon']);
});
