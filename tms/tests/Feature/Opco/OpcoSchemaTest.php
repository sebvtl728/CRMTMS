<?php

use App\Modules\Core\Companies\Company;
use App\Modules\Core\References\CapFormationReferenceSeeder;
use App\Modules\Crm\CrmServiceProvider;
use App\Modules\Crm\Public\Funders;
use App\Modules\Opco\Models\OpcoDossier;
use App\Modules\Opco\OpcoConfigs;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

require_once __DIR__.'/../Connectors/Support/opco.php';

beforeEach(function () {
    inTenant();
    CrmServiceProvider::registerReferenceUsage();
    CapFormationReferenceSeeder::run(tenant());
});

function osDossier(?string $fundingId, string $numero): OpcoDossier
{
    return OpcoDossier::query()->create([
        'connector_key' => 'opco_akto', 'connector_config_id' => (string) Str::uuid7(), 'funding_id' => $fundingId,
        'numero_interne' => $numero, 'etat' => 'ENGAGE',
    ]);
}

it('creates the OPCO tables with tenant, RLS and the uniqueness rules', function () {
    foreach (['opco_connections', 'opco_dossiers', 'opco_instalments', 'opco_invoice_transmissions'] as $t) {
        $row = DB::selectOne('select relrowsecurity, relforcerowsecurity from pg_class where relname = ?', [$t]);
        expect($row?->relrowsecurity, $t)->toBeTrue()->and($row->relforcerowsecurity, $t)->toBeTrue();
    }
    osDossier(null, '1');
    osDossier(null, '2');
    $funding = (string) Str::uuid7();
    osDossier($funding, '3');

    expect(fn () => osDossier($funding, '4'))->toThrow(UniqueConstraintViolationException::class);
});

it('finds the configuration of an OPCO for a company, then for the whole organisme', function () {
    $company = Company::factory()->create();
    $other = Company::factory()->create();
    $wide = opcoConfig();
    $own = opcoConfig(companyId: $company->id);

    expect(OpcoConfigs::for('opco_akto', $company->id)?->id)->toBe($own->id)
        ->and(OpcoConfigs::for('opco_akto', $other->id)?->id)->toBe($wide->id)
        ->and(OpcoConfigs::for('opco_ep', $company->id))->toBeNull()
        ->and(collect(OpcoConfigs::active())->pluck('id')->sort()->values()->all())->toBe(collect([$wide->id, $own->id])->sort()->values()->all());

    opcoConfig(key: 'opco_ep', enabled: false);
    expect(OpcoConfigs::active())->toHaveCount(2);
});

it('finds the funder fiche of an OPCO by its official name when none is set', function () {
    $akto = app(Funders::class)->ensure('AKTO', 'opco', 'akto')['id'];
    $c = opcoConfig();

    expect(OpcoConfigs::funderOf($c))->toBe($akto)
        ->and(OpcoConfigs::byFunder($akto, null)?->id)->toBe($c->id)
        ->and(OpcoConfigs::connection($c)->connector_config_id)->toBe($c->id)
        ->and(OpcoConfigs::connection($c)->id)->toBe(OpcoConfigs::connection($c)->id);
});
