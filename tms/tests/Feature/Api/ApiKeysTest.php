<?php

use App\Modules\Api\Keys\ApiKey;
use App\Modules\Api\Keys\ApiKeys;
use App\Modules\Core\Tenancy\Tenant;
use App\Modules\Core\Tenancy\TenantContext;
use App\Modules\Crm\Organisations\Organisation;
use App\Modules\Crm\Public\FicheLinks;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

require_once __DIR__.'/Support/api.php';

it('creates a key whose secret is shown once and stored hashed', function () {
    $by = admin();
    ['key' => $key, 'secret' => $secret] = ApiKeys::create('Site web', ['catalogue.read'], null, $by);

    expect($secret)->toMatch('/^oct_[A-Za-z0-9]{8}_[A-Za-z0-9]{40}$/')
        ->and($key->fresh()->secret_hash)->toBe(hash('sha256', $secret))
        ->and($key->toArray())->not->toHaveKey('secret_hash')
        ->and($key->prefix)->toBe(substr($secret, 4, 8));

    $row = (array) DB::table('api_keys')->where('id', $key->id)->first();
    foreach ($row as $value) {
        expect((string) json_encode($value))->not->toContain(substr($secret, 13));
    }

    $audit = DB::table('audit_logs')->where('event', 'api.key.created')->first();
    expect($audit)->not->toBeNull()
        ->and(json_encode($audit))->not->toContain(substr($secret, 13));
});

it('authenticates the exact secret only', function () {
    $by = admin();
    ['key' => $key, 'secret' => $secret] = ApiKeys::create('Site web', ['catalogue.read'], null, $by);

    expect(ApiKeys::authenticate($secret)?->id)->toBe($key->id)
        ->and(ApiKeys::authenticate(substr($secret, 0, -1).(str_ends_with($secret, 'a') ? 'b' : 'a')))->toBeNull()
        ->and(ApiKeys::authenticate('oct_x'))->toBeNull()
        ->and(ApiKeys::authenticate(''))->toBeNull()
        ->and($key->fresh()->last_used_at)->toBeNull();

    ApiKeys::revoke($key, $by);
    expect(ApiKeys::authenticate($secret))->toBeNull();
});

it('refuses two active keys with the same name', function () {
    $by = admin();
    ['key' => $first] = ApiKeys::create('Site web', [], null, $by);

    expect(fn () => ApiKeys::create('Site web', [], null, $by))->toThrow(ValidationException::class);

    ApiKeys::revoke($first, $by);
    expect(ApiKeys::create('Site web', [], null, $by)['key'])->toBeInstanceOf(ApiKey::class);
});

it('refuses to revoke a key twice', function () {
    $by = admin();
    ['key' => $key] = ApiKeys::create('Site web', [], null, $by);
    ApiKeys::revoke($key, $by);

    ApiKeys::revoke($key->fresh(), $by);
})->throws(HttpException::class);

it('drops unknown function keys', function () {
    ['key' => $key] = ApiKeys::create('Site web', ['catalogue.read', 'inconnue'], null, admin());

    expect($key->fresh()->functions)->toBe(['catalogue.read']);
});

it('never finds a key of another tenant', function () {
    $other = Tenant::factory()->create();
    $secret = app(TenantContext::class)->run($other, function () use ($other) {
        return ApiKeys::create('Site web', ['catalogue.read'], null, userIn($other))['secret'];
    });

    inTenant();
    expect(ApiKeys::authenticate($secret))->toBeNull();
});

it('moves the prescriber of a key to the kept organisation on a merge', function () {
    apiSetUp();
    $drop = Organisation::query()->create(['name' => 'CARSAT doublon']);
    $keep = Organisation::query()->create(['name' => 'CARSAT']);
    apiKey(['trainee_lists.receive'], 'CARSAT', $drop->id);

    FicheLinks::merge('organisation', $keep->id, $drop->id);

    expect(ApiKey::query()->sole()->prescriber_organisation_id)->toBe($keep->id);
});

it('never answers a cross-origin browser request', function () {
    apiSetUp();
    $this->call('OPTIONS', API_HOST.'/api/v1/formations', [], [], [], [
        'HTTP_ORIGIN' => 'https://site.example.org', 'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'GET',
    ])->assertHeaderMissing('Access-Control-Allow-Origin');
    apiGet('moi', apiKey(), ['Origin' => 'https://site.example.org'])->assertOk()->assertHeaderMissing('Access-Control-Allow-Origin');
});
