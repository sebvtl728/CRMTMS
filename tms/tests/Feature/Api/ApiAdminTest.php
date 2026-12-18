<?php

use App\Modules\Api\Calls\ApiCall;
use App\Modules\Api\Keys\ApiKey;
use App\Modules\Api\Keys\ApiKeys;
use App\Modules\Api\Switches\ApiSwitches;
use App\Modules\Core\References\ReferenceItem;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Crm\Organisations\Organisation;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->admin = admin(twoFactor: true);
});

it('needs api.manage', function () {
    $assistant = assistant(twoFactor: true);
    $this->actingAs($assistant)->get(route('admin.api.index'))->assertForbidden();
    $this->actingAs($assistant)->post(route('admin.api.keys.store'), ['name' => 'Site', 'functions' => []])->assertForbidden();

    $this->actingAs($this->admin)->get(route('admin.api.index'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('admin/api')
            ->has('functions', 5)
            ->where('functions.0.key', 'catalogue.read')
            ->where('functions.0.on', false)
            ->where('base_url', fn (string $url) => str_ends_with($url, '/api/v1')));
});

it('shows the secret once after creating a key', function () {
    $this->actingAs($this->admin)->post(route('admin.api.keys.store'), ['name' => 'Site web', 'functions' => ['catalogue.read']])
        ->assertRedirect(route('admin.api.index'));

    $secret = null;
    $this->actingAs($this->admin)->get(route('admin.api.index'))
        ->assertInertia(function (Assert $page) use (&$secret) {
            $page->where('keys.0.name', 'Site web')->where('keys.0.functions', ['catalogue.read'])
                ->where('new_secret', function ($value) use (&$secret) {
                    $secret = $value['secret'] ?? null;

                    return $value !== null && $value['name'] === 'Site web';
                });
        });
    expect(ApiKeys::authenticate((string) $secret)?->name)->toBe('Site web');

    $this->actingAs($this->admin)->get(route('admin.api.index'))
        ->assertInertia(fn (Assert $page) => $page->where('new_secret', null));
});

it('switches a function on and off with an audit line', function () {
    $this->actingAs($this->admin)->put(route('admin.api.functions.update', 'sessions.read'), ['on' => true])->assertRedirect();
    expect(ApiSwitches::enabled('sessions.read'))->toBeTrue();

    $this->actingAs($this->admin)->put(route('admin.api.functions.update', 'sessions.read'), ['on' => false])->assertRedirect();
    expect(ApiSwitches::enabled('sessions.read'))->toBeFalse()
        ->and(DB::table('audit_logs')->where('event', 'like', 'api.function.%')->count())->toBe(2);

    $this->actingAs($this->admin)->put(route('admin.api.functions.update', 'inconnue'), ['on' => true])->assertNotFound();
});

it('updates and revokes a key', function () {
    ['key' => $key] = ApiKeys::create('Site web', ['catalogue.read'], null, $this->admin);

    $this->actingAs($this->admin)->put(route('admin.api.keys.update', $key), ['name' => 'Site', 'functions' => ['sessions.read']])->assertRedirect();
    expect($key->fresh()->name)->toBe('Site')->and($key->fresh()->functions)->toBe(['sessions.read']);

    $this->actingAs($this->admin)->delete(route('admin.api.keys.revoke', $key))->assertRedirect();
    expect($key->fresh()->revoked_at)->not->toBeNull();

    $this->actingAs($this->admin)->get(route('admin.api.index'))
        ->assertInertia(fn (Assert $page) => $page->has('keys', 1)->where('keys.0.revoked_at', fn ($v) => $v !== null));
});

it('links a key to a CRM organisation as prescriber', function () {
    $carsat = Organisation::query()->create(['name' => 'CARSAT Centre']);

    $this->actingAs($this->admin)->post(route('admin.api.keys.store'), ['name' => 'CARSAT', 'functions' => ['trainee_lists.receive'], 'prescriber_organisation_id' => $carsat->id])
        ->assertRedirect();
    expect(ApiKey::query()->where('name', 'CARSAT')->value('prescriber_organisation_id'))->toBe($carsat->id);

    $this->actingAs($this->admin)->post(route('admin.api.keys.store'), ['name' => 'Autre', 'functions' => [], 'prescriber_organisation_id' => '0190a0a0-0000-7000-8000-000000000000'])
        ->assertSessionHasErrors('prescriber_organisation_id');

    $this->actingAs($this->admin)->getJson(route('admin.api.organisations', ['q' => 'carsat']))
        ->assertOk()->assertJsonPath('0.id', $carsat->id);

    $this->actingAs($this->admin)->get(route('admin.api.index'))
        ->assertInertia(fn (Assert $page) => $page->where('keys.0.prescriber', ['id' => $carsat->id, 'label' => 'CARSAT Centre']));
});

it('sets the origin of received candidatures', function () {
    $origin = ReferenceItem::query()->create(['list' => ReferenceList::ContactOrigin, 'code' => 'api-site', 'label' => 'Site web (API)', 'position' => 99, 'is_system' => false, 'meta' => []]);
    $das = ReferenceItem::query()->create(['list' => ReferenceList::Das, 'code' => 'api-das', 'label' => 'DAS API', 'position' => 99, 'is_system' => false, 'meta' => []]);

    $this->actingAs($this->admin)->put(route('admin.api.origin.update'), ['origin_id' => $origin->id])->assertRedirect();
    expect(ApiSwitches::originId())->toBe($origin->id);

    $this->actingAs($this->admin)->put(route('admin.api.origin.update'), ['origin_id' => $das->id])->assertSessionHasErrors('origin_id');
    $this->actingAs($this->admin)->put(route('admin.api.origin.update'), ['origin_id' => null])->assertRedirect();
    expect(ApiSwitches::originId())->toBeNull();
});

it('lists recent calls without personal data', function () {
    ['key' => $key] = ApiKeys::create('Site web', ['catalogue.read'], null, $this->admin);
    ApiCall::query()->create(['api_key_id' => $key->id, 'function' => 'catalogue.read', 'method' => 'GET', 'path_pattern' => 'api/v1/formations', 'status' => 200, 'duration_ms' => 12, 'items' => 4, 'ip_hash' => str_repeat('a', 64)]);
    ApiCall::query()->create(['api_key_id' => null, 'function' => null, 'method' => 'GET', 'path_pattern' => 'api/v1/moi', 'status' => 401, 'duration_ms' => 3, 'items' => 0, 'ip_hash' => str_repeat('b', 64)]);

    $this->actingAs($this->admin)->get(route('admin.api.index', ['status' => 'erreurs']))
        ->assertInertia(fn (Assert $page) => $page->has('calls', 1)->where('calls.0.status', 401)->where('calls.0.key_name', null)->missing('calls.0.ip_hash'));

    $this->actingAs($this->admin)->get(route('admin.api.index'))
        ->assertInertia(fn (Assert $page) => $page->has('calls', 2));
});
