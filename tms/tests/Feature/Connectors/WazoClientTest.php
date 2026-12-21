<?php

use App\Modules\Connectors\Core\HostPolicy;
use App\Modules\Connectors\Wazo\WazoClient;
use App\Modules\Connectors\Wazo\WazoFailed;
use App\Modules\Connectors\Wazo\WazoRetryLater;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

require_once __DIR__.'/Support/wazo.php';

beforeEach(function () {
    HostPolicy::resolveUsing(fn (string $host): array => ['192.168.1.20']);
    Http::swap((new Factory)->preventStrayRequests());
    inTenant();
});
afterEach(fn () => HostPolicy::resolveUsing(null));

it('asks a token once, keeps it encrypted under the tenant, and sends it in X-Auth-Token', function () {
    fakeWazo();
    $c = wazoConfig();
    $client = app(WazoClient::class);

    expect($client->version($c))->toBe('26.05');
    $client->version($c);

    Http::assertSentCount(3);
    Http::assertSent(fn ($r) => str_ends_with($r->url(), '/token') && $r->hasHeader('Authorization', 'Basic '.base64_encode('octopus:'.WAZO_PASSWORD)));
    Http::assertSent(fn ($r) => str_ends_with($r->url(), '/infos') && $r->hasHeader('X-Auth-Token', 'jeton-wazo-1') && ! $r->hasHeader('Authorization'));
    expect(WazoClient::cacheKey($c))->toStartWith("tenant:{$c->tenant_id}:")
        ->and(Cache::get(WazoClient::cacheKey($c)))->not->toBeNull()->not->toContain('jeton-wazo-1');
});

it('renews the token once on a 401', function () {
    $infos = Http::sequence()->push('', 401)->push(['wazo_version' => '26.05']);
    fakeWazo(over: [WAZO_URL.'/api/confd/1.1/infos' => $infos]);

    expect(app(WazoClient::class)->version(wazoConfig()))->toBe('26.05');
    Http::assertSentCount(4);
});

it('names the missing right when a fresh token is still refused', function (int $status) {
    fakeWazo(over: [WAZO_URL.'/api/call-logd/1.0/cdr*' => Http::response(['reason' => 'texte du serveur'], $status)]);

    expect(fn () => app(WazoClient::class)->checkCallLog(wazoConfig()))
        ->toThrow(WazoFailed::class, 'Le compte Wazo n\'a pas le droit « call-logd.cdr.read » : ajoutez-le sur le standard.');
})->with([401, 403]);

it('says the credentials are refused, as a configuration error', function () {
    fakeWazo(over: [WAZO_URL.'/api/auth/0.1/token' => Http::response(['reason' => 'Authentication Failed'], 401)]);

    try {
        app(WazoClient::class)->version(wazoConfig());
        $this->fail('No refusal.');
    } catch (WazoFailed $e) {
        expect($e->configuration)->toBeTrue()->and($e->getMessage())->toBe('Identifiant ou mot de passe refusé par Wazo.');
    }
});

it('retries later when Wazo is down or does not answer', function () {
    fakeWazo(over: [WAZO_URL.'/api/confd/1.1/infos' => Http::response('panne interne', 503)]);
    expect(fn () => app(WazoClient::class)->version(wazoConfig()))->toThrow(WazoRetryLater::class, 'Wazo est indisponible (HTTP 503).');

    Http::swap((new Factory)->preventStrayRequests());
    fakeWazo(over: [WAZO_URL.'/api/confd/1.1/infos' => Http::failedConnection()]);
    expect(fn () => app(WazoClient::class)->version(wazoConfig()))->toThrow(WazoRetryLater::class, 'Wazo est injoignable');
});

it('reads every page of users, the first number of each', function () {
    $page = fn (int $from, int $n) => array_map(fn (int $i) => wazoUser("uuid-{$i}", "Prénom{$i}", 'Nom', "p{$i}@ex.fr", (string) (100 + $i)), range($from, $from + $n - 1));
    fakeWazo(over: [WAZO_URL.'/api/confd/1.1/users*' => Http::sequence()
        ->push(['total' => 203, 'items' => $page(1, 200)])
        ->push(['total' => 203, 'items' => [...$page(201, 2), ['uuid' => null, 'firstname' => 'Sans identifiant']]])]);

    $users = app(WazoClient::class)->users(wazoConfig());

    expect($users)->toHaveCount(202)
        ->and($users[0])->id->toBe('uuid-1')->name->toBe('Prénom1 Nom')->email->toBe('p1@ex.fr')->extension->toBe('101');
    Http::assertSent(fn ($r) => str_contains($r->url(), 'offset=200'));
});

it('never calls an address that is now internal', function () {
    fakeWazo();
    $c = wazoConfig();
    HostPolicy::resolveUsing(fn (string $host): array => ['169.254.169.254']);

    expect(fn () => app(WazoClient::class)->version($c))->toThrow(WazoFailed::class, 'une adresse locale ou réservée');
    Http::assertNothingSent();
});

it('refuses an answer that is not the list of users', function () {
    fakeWazo(over: [WAZO_URL.'/api/confd/1.1/users*' => Http::response('<html>maintenance</html>')]);

    expect(fn () => app(WazoClient::class)->users(wazoConfig()))->toThrow(WazoFailed::class, 'Réponse inattendue');
});

it('pins the checked address, follows no redirect and trusts the saved authority only', function () {
    $options = [];
    Http::fake(function ($request, array $sent) use (&$options) {
        $options[] = $sent;

        return Http::response(str_ends_with($request->url(), '/token') ? ['data' => ['token' => 'jeton-wazo-1']] : ['wazo_version' => '26.05']);
    });

    app(WazoClient::class)->version(wazoConfig());
    expect($options)->toHaveCount(2)->each(fn ($o) => $o
        ->allow_redirects->toBeFalse()
        ->verify->toBeTrue()
        ->curl->toBe([CURLOPT_RESOLVE => ['standard.wazo-test.fr:443:192.168.1.20']]));

    $options = [];
    app(WazoClient::class)->version(wazoConfig(['ca_certificate' => 'PEM']));
    expect($options)->not->toBeEmpty();
    foreach ($options as $sent) {
        expect($sent['curl'][CURLOPT_CAINFO_BLOB])->toBe('PEM')
            // A directory without any authority: the public ones are left out.
            ->and($sent['verify'])->toBeDirectory()
            ->and(preg_grep('/^[0-9a-f]{8}\.\d+$/', scandir($sent['verify'])))->toBe([]);
    }
});
