<?php

use App\Modules\Connectors\Core\ConnectorConfig;
use App\Modules\Connectors\Core\ConnectorRegistry;
use App\Modules\Connectors\Core\HostPolicy;
use App\Modules\Connectors\Opco\OpcoConnector;
use App\Modules\Connectors\Opco\Opcos\AktoConnector;
use App\Modules\Connectors\Opco\Opcos\OpcoEpConnector;
use App\Modules\Core\Companies\Company;
use App\Modules\Crm\Public\Funders;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;

require_once __DIR__.'/Support/opco.php';

beforeEach(function () {
    HostPolicy::resolveUsing(fn (string $host): array => ['203.0.113.10']);
    Http::swap((new Factory)->preventStrayRequests());
    inTenant();
});
afterEach(fn () => HostPolicy::resolveUsing(null));

/** @return array<string, mixed> */
function opcoPayload_(array $settings = [], ?string $companyId = null): array
{
    return [
        'company_id' => $companyId,
        'enabled' => true,
        'settings' => ['api_url' => OPCO_API, 'token_url' => OPCO_TOKEN_URL, 'scope' => '', 'switch_on' => '2027-03-01', ...$settings],
        'secrets' => ['client_id' => 'client-akto', 'client_secret' => OPCO_CLIENT_SECRET, 'cfa_key' => OPCO_CFA_KEY],
    ];
}

it('registers one connector per official OPCO, keys and labels following the CRM list', function () {
    $official = collect(app(Funders::class)->officialOpcos())->pluck('label', 'key');
    foreach (OpcoConnector::ALL as $class) {
        expect(app(ConnectorRegistry::class)->has($class::key()))->toBeTrue()
            ->and($official)->toHaveKey($class::officialKey())
            ->and($class::label())->toStartWith($official[$class::officialKey()]);
    }
    expect(OpcoConnector::ALL)->toHaveCount(11)->and(AktoConnector::key())->toBe('opco_akto')->and(OpcoEpConnector::key())->toBe('opco_ep')
        ->and(collect(OpcoConnector::ALL)->map(fn ($c) => $c::officialKey())->unique())->toHaveCount(11);
});

it('tests the connection: token, status, then the expiry of the CFA key', function () {
    Company::factory()->create(['is_default' => true, 'siret' => '98765432400019']);
    Http::fake([
        OPCO_TOKEN_URL => Http::response(opcoTokenResponse()),
        OPCO_API.'/v1/status' => Http::response(['status' => 'healthy']),
        OPCO_API.'/v2/cfakeyinfo*' => Http::response(['dateFinValidite' => '2028-01-02', 'status' => 'success', 'code' => 0]),
    ]);

    $r = app(AktoConnector::class)->test(opcoConfig());

    expect($r->ok)->toBeTrue()->and($r->message)->toBe('Connexion à AKTO (API Convergence) réussie. Clé CFA valable jusqu\'au 02/01/2028.');
    Http::assertSent(fn ($req) => str_contains($req->url(), 'siren=987654324'));
});

it('tests OPCO EP through the dossier states, which check the CFA key, since it has no cfakeyinfo', function () {
    Company::factory()->create(['is_default' => true, 'siret' => '98765432400019']);
    Http::fake([
        OPCO_TOKEN_URL => Http::response(opcoTokenResponse()),
        OPCO_API.'/v1/status' => Http::response(['status' => 'healthy']),
        OPCO_API.'/v2/dossiers/etats?*' => Http::response(['total' => 0, 'count' => 0, 'page' => 1, 'EtatDossierResult' => []]),
    ]);

    $r = app(OpcoEpConnector::class)->test(opcoConfig(key: 'opco_ep'));

    expect($r->ok)->toBeTrue()->and($r->message)->toBe('Connexion à OPCO EP (API Convergence) réussie. Clé CFA acceptée (OPCO EP ne donne pas sa date de fin).');
    Http::assertSent(fn ($req) => str_contains($req->url(), '/v2/dossiers/etats') && str_contains($req->url(), 'numeroPage=1'));
    Http::assertNotSent(fn ($req) => str_contains($req->url(), 'cfakeyinfo'));
});

it('reports a CFA key refused by OPCO EP on the dossier states', function () {
    Company::factory()->create(['is_default' => true, 'siret' => '98765432400019']);
    Http::fake([
        OPCO_TOKEN_URL => Http::response(opcoTokenResponse()),
        OPCO_API.'/v1/status' => Http::response(['status' => 'healthy']),
        OPCO_API.'/v2/dossiers/etats?*' => Http::response(['errors' => [['code' => 403]]], 403),
    ]);

    $r = app(OpcoEpConnector::class)->test(opcoConfig(key: 'opco_ep'));

    expect($r->ok)->toBeFalse()->and($r->message)->toBe('Clé CFA refusée ou expirée : renouvelez-la sur le portail de l\'OPCO.');
});

it('reports a refused CFA key without throwing nor showing a secret', function () {
    Company::factory()->create(['is_default' => true, 'siret' => '98765432400019']);
    Http::fake([
        OPCO_TOKEN_URL => Http::response(opcoTokenResponse()),
        OPCO_API.'/v1/status' => Http::response(['errors' => [['code' => 403, 'description' => 'Clé '.OPCO_CFA_KEY.' refusée']]], 403),
    ]);

    $r = app(AktoConnector::class)->test(opcoConfig());

    expect($r->ok)->toBeFalse()->and($r->message)->toBe('Clé CFA refusée ou expirée : renouvelez-la sur le portail de l\'OPCO.')
        ->and($r->message)->not->toContain(OPCO_CFA_KEY);
});

it('saves the settings per company and never sends the secrets back', function () {
    $this->actingAs(admin(twoFactor: true));
    $company = Company::factory()->create(['is_default' => true]);

    $this->put('/admin/connectors/opco_akto', opcoPayload_(companyId: $company->id))->assertRedirect()->assertSessionHasNoErrors();

    $config = ConnectorConfig::query()->where('connector_key', 'opco_akto')->where('company_id', $company->id)->firstOrFail();
    expect($config->settings['switch_on'])->toBe('2027-03-01')->and($config->secret('cfa_key'))->toBe(OPCO_CFA_KEY);

    $page = $this->get('/admin/connectors/opco_akto?company='.$company->id)->assertOk();
    expect($page->getContent())->not->toContain(OPCO_CFA_KEY)->not->toContain(OPCO_CLIENT_SECRET);
});

it('refuses a switch date or an API URL that is not acceptable', function () {
    $this->actingAs(admin(twoFactor: true));

    $this->put('/admin/connectors/opco_akto', opcoPayload_(['switch_on' => '01/03/2027']))->assertSessionHasErrors('settings.switch_on');
    $this->put('/admin/connectors/opco_akto', opcoPayload_(['api_url' => 'http://api.opco-test.fr']))->assertSessionHasErrors('settings.api_url');
    HostPolicy::resolveUsing(fn (string $host): array => ['127.0.0.1']);
    $this->put('/admin/connectors/opco_akto', opcoPayload_())->assertSessionHasErrors(['settings.api_url', 'settings.token_url']);
});
