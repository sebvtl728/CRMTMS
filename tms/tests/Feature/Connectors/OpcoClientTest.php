<?php

use App\Modules\Connectors\Core\HostPolicy;
use App\Modules\Connectors\Opco\Data\InvoiceLinePayload;
use App\Modules\Connectors\Opco\Data\InvoicePayload;
use App\Modules\Connectors\Opco\OpcoApiUrl;
use App\Modules\Connectors\Opco\OpcoClient;
use App\Modules\Connectors\Opco\OpcoFailed;
use App\Modules\Connectors\Opco\OpcoRetryLater;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

require_once __DIR__.'/Support/opco.php';

beforeEach(function () {
    HostPolicy::resolveUsing(fn (string $host): array => ['203.0.113.10']);
    Http::swap((new Factory)->preventStrayRequests());
    inTenant();
});
afterEach(fn () => HostPolicy::resolveUsing(null));

function opcoPayload(): InvoicePayload
{
    return new InvoicePayload('FAC-2027-00001', '2027-03-01T00:00:00+01:00', 100050, '98765432400019', 'FR7630001007941234567890185',
        [new InvoiceLinePayload('2020-CAPP-0001', '0102030405', 1, '', 'PEDAGOGIE', 1, 100050)]);
}

it('sends the three mandatory headers, the CFA key and the bearer token on every call', function () {
    Http::fake([OPCO_TOKEN_URL => Http::response(opcoTokenResponse()), OPCO_API.'/v1/status' => Http::response(['status' => 'healthy'])]);
    $c = opcoConfig();

    expect(app(OpcoClient::class)->status($c))->toBe('healthy');

    Http::assertSent(fn (Request $r) => $r->url() === OPCO_TOKEN_URL && $r['grant_type'] === 'client_credentials'
        && $r['client_secret'] === OPCO_CLIENT_SECRET && $r['scope'] === 'api://opco/.default');
    Http::assertSent(fn (Request $r) => $r->url() === OPCO_API.'/v1/status' && $r->header('EDITEUR') === ['Octopus-ERP']
        && $r->header('LOGICIEL') === ['Octopus-ERP'] && $r->header('VERSION') === [(string) config('app.version')]
        && $r->header('X-Api-Key') === [OPCO_CFA_KEY] && $r->header('Authorization') === ['Bearer jeton-1']);
});

it('caches the token per organisme, encrypted, for less than sixty minutes', function () {
    Http::fake([OPCO_TOKEN_URL => Http::response(opcoTokenResponse()), OPCO_API.'/v1/status' => Http::response(['status' => 'healthy'])]);
    $c = opcoConfig();
    $client = app(OpcoClient::class);

    $client->status($c);
    $client->status($c);

    expect(OpcoClient::cacheKey($c))->toStartWith('tenant:'.tenant()->id.':opco:'.$c->id.':token:')
        ->and(Cache::get(OpcoClient::cacheKey($c)))->toBeString()->not->toContain('jeton-1');
    Http::assertSentCount(3); // one token for two calls
});

it('retries once with a fresh token on a 401, then fails with a configuration message', function () {
    Http::fake([
        OPCO_TOKEN_URL => Http::sequence()->push(opcoTokenResponse('jeton-1'))->push(opcoTokenResponse('jeton-2')),
        OPCO_API.'/v1/status' => Http::response(['errors' => [['code' => 401, 'description' => 'Le token d\'authentification est invalide ou absent']]], 401),
    ]);
    $c = opcoConfig();

    try {
        app(OpcoClient::class)->status($c);
        $this->fail('OpcoFailed expected');
    } catch (OpcoFailed $e) {
        expect($e->configuration)->toBeTrue()
            ->and($e->getMessage())->toBe('Accès refusé par l\'OPCO : vérifiez l\'identifiant et le secret du client OAuth.');
    }
    Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/v1/status') && $r->header('Authorization') === ['Bearer jeton-2']);
});

it('reads every page of the dossier states', function () {
    Http::fake([
        OPCO_TOKEN_URL => Http::response(opcoTokenResponse()),
        OPCO_API.'/v2/dossiers/etats*' => Http::sequence()
            ->push(['total' => 3, 'count' => 2, 'page' => 1, 'EtatDossierResult' => [['numeroInterne' => '1', 'etat' => 'TRANSMIS'], ['numeroInterne' => '2', 'etat' => 'ENGAGE', 'numeroDeca' => '0102030405']]])
            ->push(['total' => 3, 'count' => 1, 'page' => 2, 'EtatDossierResult' => [['numeroInterne' => '3', 'etat' => 'SOLDE']]]),
    ]);
    $c = opcoConfig();

    $rows = iterator_to_array(app(OpcoClient::class)->dossierStates($c, '2027-01-01T00:00:00+01:00'), false);

    expect(array_map(fn ($r) => $r->numeroInterne, $rows))->toBe(['1', '2', '3'])->and($rows[1]->numeroDeca)->toBe('0102030405');
    Http::assertSent(fn (Request $r) => str_contains($r->url(), 'numeroPage=1') && str_contains($r->url(), 'dateModification='));
    Http::assertSent(fn (Request $r) => str_contains($r->url(), 'numeroPage=2'));
});

it('reads a dossier and returns null for an unknown one', function () {
    Http::fake([
        OPCO_TOKEN_URL => Http::response(opcoTokenResponse()),
        OPCO_API.'/v2/dossiers?numeroInterne=12345' => Http::response(opcoFixture('dossier-v2')),
        OPCO_API.'/v2/dossiers?numeroExterne=X&numeroDeca=Y' => Http::response(['status' => 'error'], 404),
    ]);
    $c = opcoConfig();

    expect(app(OpcoClient::class)->dossier($c, '12345')->numeroExterne)->toBe('2020-CAPP-0001')
        ->and(app(OpcoClient::class)->dossier($c, null, 'X', 'Y'))->toBeNull();
});

it('sends the invoice as multipart with the JSON and the PDF', function () {
    Http::fake([
        OPCO_TOKEN_URL => Http::response(opcoTokenResponse()),
        OPCO_API.'/v1/factures' => Http::response(['numeroInterneFacture' => '365343', 'status' => 'success', 'code' => 0]),
    ]);
    $c = opcoConfig();

    expect(app(OpcoClient::class)->sendInvoice($c, opcoPayload(), '%PDF-1.7 test', 'FAC-2027-00001.pdf'))->toBe('365343');

    Http::assertSent(function (Request $r) {
        if (! str_ends_with($r->url(), '/v1/factures') || ! $r->isMultipart()) {
            return false;
        }
        $parts = collect($r->data())->keyBy('name');

        return str_contains((string) $parts['facture']['contents'], '"montantTotal":1000.50')
            && $parts['fichier']['contents'] === '%PDF-1.7 test' && $parts['fichier']['filename'] === 'FAC-2027-00001.pdf';
    });
});

it('translates an OPCO refusal into French and keeps the OPCO message', function () {
    Http::fake([
        OPCO_TOKEN_URL => Http::response(opcoTokenResponse()),
        OPCO_API.'/v1/factures' => Http::response(['errors' => [
            ['code' => 1001, 'description' => 'La somme des montants des lignes de la facture 1000 doit correspondre au montant total 2000 de l\'entête de la facture.'],
            ['code' => 1002, 'description' => 'La date d\'émission de la facture doit être égale ou postérieure à la date d\'ouverture de l\'échéance.'],
        ], 'status' => 'error'], 400),
    ]);
    $c = opcoConfig();

    expect(fn () => app(OpcoClient::class)->sendInvoice($c, opcoPayload(), '%PDF', 'f.pdf'))
        ->toThrow(OpcoFailed::class, 'L\'OPCO a refusé la demande : La somme des montants des lignes');
});

it('asks to retry later on 429, 5xx and timeouts, never on 400, 401 or 403', function (int $status, string $class) {
    Http::fake([OPCO_TOKEN_URL => Http::response(opcoTokenResponse()), OPCO_API.'/v1/status' => Http::response(['status' => 'error'], $status, ['Retry-After' => '120'])]);

    expect(fn () => app(OpcoClient::class)->status(opcoConfig()))->toThrow($class);
})->with([[429, OpcoRetryLater::class], [503, OpcoRetryLater::class], [400, OpcoFailed::class], [403, OpcoFailed::class]]);

it('asks to retry later when the OPCO does not answer', function () {
    Http::fake([OPCO_TOKEN_URL => Http::response(opcoTokenResponse()), OPCO_API.'/v1/status' => Http::failedConnection()]);

    expect(fn () => app(OpcoClient::class)->status(opcoConfig()))->toThrow(OpcoRetryLater::class);
});

it('reads the expiry of the CFA key and refuses an unknown one', function () {
    Http::fake([
        OPCO_TOKEN_URL => Http::response(opcoTokenResponse()),
        OPCO_API.'/v2/cfakeyinfo*' => Http::sequence()
            ->push(['dateFinValidite' => '2027-06-30', 'status' => 'success', 'code' => 0])
            ->push(['errors' => [['code' => 300, 'description' => 'La clé API-KEY n\'a pas été trouvée']], 'status' => 'error'], 300),
    ]);
    $c = opcoConfig();

    expect(app(OpcoClient::class)->cfaKeyExpiresOn($c, '987654324'))->toBe('2027-06-30')
        ->and(fn () => app(OpcoClient::class)->cfaKeyExpiresOn($c, '987654324'))->toThrow(OpcoFailed::class, 'Clé CFA introuvable pour le SIREN 987654324');
});

it('refuses an API URL pointing to a private or internal address', function () {
    expect(OpcoApiUrl::problem('https://api.opco-test.fr/ApiEchangeCFA'))->toBeNull()
        ->and(OpcoApiUrl::problem('http://api.opco-test.fr'))->not->toBeNull()
        ->and(OpcoApiUrl::problem('https://api.opco-test.fr/a?b=1'))->not->toBeNull();

    HostPolicy::resolveUsing(fn (string $host): array => ['10.0.0.5']);
    expect(OpcoApiUrl::problem('https://api.opco-test.fr'))->toContain('réseau privé');
    expect(fn () => app(OpcoClient::class)->status(opcoConfig()))->toThrow(OpcoFailed::class);
});

it('fails with a configuration message when a setting is missing', function () {
    $c = opcoConfig(['api_url' => '']);

    try {
        app(OpcoClient::class)->status($c);
        $this->fail('OpcoFailed expected');
    } catch (OpcoFailed $e) {
        expect($e->configuration)->toBeTrue()->and($e->getMessage())->toStartWith('Configuration OPCO incomplète');
    }
});

it('never writes a secret in an error message', function () {
    Http::fake([
        OPCO_TOKEN_URL => Http::response(opcoTokenResponse()),
        OPCO_API.'/v1/status' => Http::response(['errors' => [['code' => 1, 'description' => 'Clé '.OPCO_CFA_KEY.' et secret '.OPCO_CLIENT_SECRET.' refusés']]], 400),
    ]);

    try {
        app(OpcoClient::class)->status(opcoConfig());
        $this->fail('OpcoFailed expected');
    } catch (OpcoFailed $e) {
        expect($e->getMessage())->not->toContain(OPCO_CFA_KEY)->not->toContain(OPCO_CLIENT_SECRET);
    }
});
