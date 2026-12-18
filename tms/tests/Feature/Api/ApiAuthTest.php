<?php

use App\Modules\Api\Keys\ApiKeys;
use App\Modules\Api\Public\ApiCaller;
use App\Modules\Api\Public\ApiFunctions;
use App\Modules\Api\Public\ApiResult;
use App\Modules\Api\Switches\ApiSwitches;
use App\Modules\Core\Tenancy\Tenant;
use App\Modules\Core\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/Support/api.php';

beforeEach(function () {
    config(['tms.mode' => 'multi']);
    apiSetUp();
    ApiFunctions::register('catalogue.read', fn (Request $r, ApiCaller $c): ApiResult => ApiResult::ok(['ok' => true, 'cle' => $c->name], 3));
});

it('answers 401 the same way without key, with a wrong key or a revoked key', function () {
    ['key' => $key, 'secret' => $revoked] = ApiKeys::create('Ancienne', [], null, $this->admin);
    ApiKeys::revoke($key, $this->admin);

    $bodies = [];
    foreach ([null, 'oct_AAAAAAAA_'.str_repeat('a', 40), $revoked] as $secret) {
        $response = apiGet('moi', $secret)->assertStatus(401);
        $bodies[] = $response->json();
    }

    expect($bodies[0])->toBe(['erreur' => ['code' => 'cle_invalide', 'message' => "Clé d'accès absente ou invalide."]])
        ->and($bodies[1])->toBe($bodies[0])
        ->and($bodies[2])->toBe($bodies[0]);
});

it('refuses a key passed in the query string', function () {
    $secret = apiKey();

    test()->getJson(API_HOST.'/api/v1/moi?cle='.$secret)->assertStatus(401);
});

it('refuses a key of another tenant on this host', function () {
    $other = Tenant::factory()->create();
    $secret = app(TenantContext::class)->run($other, fn () => ApiKeys::create('Site web', ['catalogue.read'], null, userIn($other))['secret']);

    apiGet('moi', $secret)->assertStatus(401)->assertJsonPath('erreur.code', 'cle_invalide');
});

it('opens a function only when switched on and ticked', function () {
    $ticked = apiKey(['catalogue.read'], 'Cochée');
    $unticked = apiKey(['sessions.read'], 'Non cochée');

    apiGet('formations', $ticked)->assertStatus(403)
        ->assertExactJson(['erreur' => ['code' => 'fonction_fermee', 'message' => "Cette fonction n'est pas ouverte pour cette clé."]]);

    ApiSwitches::set('catalogue.read', true, $this->admin);
    apiGet('formations', $unticked)->assertStatus(403);
    apiGet('formations', $ticked)->assertOk()->assertExactJson(['ok' => true, 'cle' => 'Cochée']);

    ApiSwitches::set('catalogue.read', false, $this->admin);
    apiGet('formations', $ticked)->assertStatus(403);
});

it('lists the open functions on /moi', function () {
    $secret = apiKey(['catalogue.read', 'sessions.read']);
    ApiSwitches::set('catalogue.read', true, $this->admin);

    apiGet('moi', $secret)->assertOk()->assertExactJson([
        'cle' => ['nom' => 'Site web', 'debut' => substr($secret, 0, 12)],
        'fonctions' => [['cle' => 'catalogue.read', 'libelle' => ApiFunctions::labels()['catalogue.read']]],
    ]);
});

it('throttles per key', function () {
    $secret = apiKey();
    $other = apiKey(name: 'Autre');
    ApiSwitches::set('catalogue.read', true, $this->admin);

    for ($i = 0; $i < 60; $i++) {
        apiGet('formations', $secret)->assertOk();
    }
    apiGet('formations', $secret)->assertStatus(429)
        ->assertJsonPath('erreur.code', 'trop_de_requetes')
        ->assertHeader('Retry-After');
    apiGet('formations', $other)->assertOk();
});

it('blocks an IP after 30 failed attempts', function () {
    $secret = apiKey();
    for ($i = 0; $i < 30; $i++) {
        apiGet('moi', 'oct_AAAAAAAA_'.str_repeat('b', 40))->assertStatus(401);
    }

    apiGet('moi', $secret)->assertStatus(429)->assertJsonPath('erreur.code', 'trop_de_requetes');
});

it('logs each call without body nor query', function () {
    $secret = apiKey();

    test()->getJson(API_HOST.'/api/v1/moi?email=lea@example.org', ['Authorization' => "Bearer $secret"])->assertOk();
    apiGet('moi', null)->assertStatus(401);

    $calls = DB::table('api_calls')->orderBy('created_at')->get();
    expect($calls)->toHaveCount(2)
        ->and($calls[0]->status)->toBe(200)
        ->and($calls[0]->path_pattern)->toBe('api/v1/moi')
        ->and($calls[0]->ip_hash)->toMatch('/^[0-9a-f]{64}$/')
        ->and($calls[0]->api_key_id)->not->toBeNull()
        ->and(json_encode($calls))->not->toContain('lea@example.org')
        ->and($calls[1]->status)->toBe(401)
        ->and($calls[1]->api_key_id)->toBeNull();
});

it('records the number of items of a call', function () {
    $secret = apiKey();
    ApiSwitches::set('catalogue.read', true, $this->admin);

    apiGet('formations', $secret)->assertOk();

    expect(DB::table('api_calls')->value('items'))->toBe(3)
        ->and(DB::table('api_calls')->value('function'))->toBe('catalogue.read');
});

it('answers JSON for an unknown host', function () {
    test()->getJson('http://inconnu.example.test/api/v1/moi')
        ->assertStatus(404)->assertJsonPath('erreur.code', 'organisme_introuvable');
});

it('answers a validation error in the convention', function () {
    ApiFunctions::register('catalogue.read', function (Request $r): ApiResult {
        $r->validate(['du' => ['required', 'date']]);

        return ApiResult::ok([]);
    });
    $secret = apiKey();
    ApiSwitches::set('catalogue.read', true, $this->admin);

    $response = apiGet('formations', $secret)->assertStatus(422);
    expect($response->json('erreur.code'))->toBe('donnees_invalides')
        ->and($response->json('erreur.message'))->toBe('Les données envoyées sont invalides.')
        ->and($response->json('erreur.champs'))->toHaveKey('du');
});

it('audits the switches', function () {
    ApiSwitches::set('catalogue.read', true, $this->admin);
    ApiSwitches::set('catalogue.read', false, $this->admin);

    expect(DB::table('audit_logs')->whereIn('event', ['api.function.enabled', 'api.function.disabled'])->count())->toBe(2)
        ->and(ApiSwitches::enabled('catalogue.read'))->toBeFalse();
});
