<?php

use App\Modules\Connectors\Core\ConnectorConfig;
use App\Modules\Connectors\Core\HostPolicy;
use App\Modules\Connectors\Wazo\WazoConnector;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;

require_once __DIR__.'/Support/wazo.php';

beforeEach(function () {
    HostPolicy::resolveUsing(fn (string $host): array => ['192.168.1.20']);
    Http::swap((new Factory)->preventStrayRequests());
    inTenant();
});
afterEach(fn () => HostPolicy::resolveUsing(null));

/** @return array<string, mixed> */
function wazoPayload(array $settings = [], ?string $password = WAZO_PASSWORD): array
{
    return ['company_id' => null, 'enabled' => true, 'secrets' => ['password' => $password],
        'settings' => ['api_url' => WAZO_URL, 'username' => 'octopus', 'outgoing_context' => '', 'outgoing_prefix' => '', 'ca_certificate' => '', ...$settings]];
}

function selfSignedCertificate(): string
{
    $key = openssl_pkey_new(['private_key_bits' => 2048]);
    openssl_x509_export(openssl_csr_sign(openssl_csr_new(['commonName' => 'wazo.test'], $key), null, $key, 30), $pem);

    return $pem;
}

it('tests the whole access and says what it found, without placing a call', function () {
    fakeWazo([wazoUser('uuid-1', 'Alice'), wazoUser('uuid-2', 'Bruno')]);

    $r = app(WazoConnector::class)->test(wazoConfig());

    expect($r->ok)->toBeTrue()->and($r->message)->toBe('Connexion à Wazo 26.05 réussie : 2 utilisateurs, journal des appels lisible, appels autorisés.');
    Http::assertSent(fn ($q) => $q->method() === 'HEAD' && str_contains($q->url(), 'scope=calld.calls.create'));
    Http::assertNotSent(fn ($q) => str_contains($q->url(), '/api/calld/'));
});

it('succeeds without the right to call, and says so', function () {
    fakeWazo([wazoUser('uuid-1', 'Alice')], [WAZO_URL.'/api/auth/0.1/token/*' => Http::response('', 403)]);

    $r = app(WazoConnector::class)->test(wazoConfig());

    expect($r->ok)->toBeTrue()->and($r->message)->toBe('Connexion à Wazo 26.05 réussie : 1 utilisateur, journal des appels lisible. Le clic pour appeler demande en plus le droit « calld.calls.create ».');
});

it('reports a failure without a secret nor the text of the server', function () {
    fakeWazo([wazoUser('uuid-1', 'Alice')], [WAZO_URL.'/api/call-logd/1.0/cdr*' => Http::response(['reason' => 'jeton-wazo-1 '.WAZO_PASSWORD], 400)]);

    $r = app(WazoConnector::class)->test(wazoConfig());

    expect($r->ok)->toBeFalse()->and($r->message)->toBe('Wazo a refusé la demande (HTTP 400).');
});

it('saves the settings and never sends the password back', function () {
    $this->actingAs(admin(twoFactor: true));

    $this->put('/admin/connectors/wazo', wazoPayload(['ca_certificate' => selfSignedCertificate(), 'outgoing_prefix' => '0']))->assertRedirect()->assertSessionHasNoErrors();

    expect(ConnectorConfig::query()->where('connector_key', 'wazo')->firstOrFail()->secret('password'))->toBe(WAZO_PASSWORD);
    expect($this->get('/admin/connectors/wazo')->assertOk()->getContent())->not->toContain(WAZO_PASSWORD);
});

it('refuses an address that is not a plain https server', function (string $url) {
    $this->actingAs(admin(twoFactor: true));

    $this->put('/admin/connectors/wazo', wazoPayload(['api_url' => $url]))->assertSessionHasErrors('settings.api_url');
})->with(['http://standard.wazo-test.fr', 'https://standard.wazo-test.fr/api', 'https://u:p@standard.wazo-test.fr', 'standard.wazo-test.fr', 'https://standard.wazo-test.fr?x=1']);

it('accepts the local network of a dedicated installation, never an internal address', function () {
    $this->actingAs(admin(twoFactor: true));
    config(['tms.connectors.allow_private_hosts' => false]);
    $this->put('/admin/connectors/wazo', wazoPayload())->assertSessionHasErrors('settings.api_url');

    config(['tms.connectors.allow_private_hosts' => true, 'tms.connectors.allow_internal_hosts' => false]);
    $this->put('/admin/connectors/wazo', wazoPayload())->assertSessionHasNoErrors();
    HostPolicy::resolveUsing(fn (string $host): array => ['127.0.0.1']);
    $this->put('/admin/connectors/wazo', wazoPayload())->assertSessionHasErrors('settings.api_url');
});

it('refuses a certificate that is not one, and a private key', function () {
    $this->actingAs(admin(twoFactor: true));
    openssl_pkey_export(openssl_pkey_new(['private_key_bits' => 2048]), $key);

    $this->put('/admin/connectors/wazo', wazoPayload(['ca_certificate' => 'bonjour']))->assertSessionHasErrors('settings.ca_certificate');
    $this->put('/admin/connectors/wazo', wazoPayload(['ca_certificate' => selfSignedCertificate().$key]))->assertSessionHasErrors('settings.ca_certificate');
});

it('asks the password again when the server changes', function () {
    $this->actingAs(admin(twoFactor: true));
    wazoConfig();

    $this->put('/admin/connectors/wazo', wazoPayload(['api_url' => 'https://autre.wazo-test.fr'], password: ''))->assertSessionHasErrors('secrets.password');
});

it('fails when the account sees no user: it is in another Wazo tenant', function () {
    fakeWazo([]);

    $r = app(WazoConnector::class)->test(wazoConfig());

    expect($r->ok)->toBeFalse()->and($r->message)->toBe('Connexion à Wazo 26.05 réussie, mais ce compte ne voit aucun utilisateur. Créez-le sur le standard dans le même tenant Wazo que vos utilisateurs.');
});
