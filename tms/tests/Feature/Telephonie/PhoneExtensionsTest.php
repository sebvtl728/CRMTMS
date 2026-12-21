<?php

use App\Modules\Connectors\Core\HostPolicy;
use App\Modules\Core\Access\Role;
use App\Modules\Core\Tenancy\Tenant;
use App\Modules\Core\Users\User;
use App\Modules\Telephonie\Extensions\PhoneExtension;
use App\Modules\Telephonie\Extensions\PhoneExtensions;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;

require_once __DIR__.'/../Connectors/Support/wazo.php';

const POSTES = '/admin/telephonie/postes';

beforeEach(function () {
    HostPolicy::resolveUsing(fn (string $host): array => ['192.168.1.20']);
    Http::swap((new Factory)->preventStrayRequests());
    inTenant();
    $this->admin = admin(twoFactor: true);
    $this->admin->forceFill(['name' => 'Alice Martin', 'email' => 'alice@ex.fr'])->save();
    $this->actingAs($this->admin);
});
afterEach(fn () => HostPolicy::resolveUsing(null));

/**
 * Saves the links user id => phone user id, from a page showing $seen
 * (by default, what is saved now).
 */
function saveLinks(array $links, array $seen = []): TestResponse
{
    $seen += PhoneExtension::query()->pluck('phone_user_id', 'user_id')->all();

    return test()->from(POSTES)->put(POSTES, ['links' => array_map(fn ($u, $p) => ['user_id' => $u, 'phone_user_id' => $p, 'previous_id' => $seen[$u] ?? null], array_keys($links), $links)]);
}

it('suggests the phone user with the same e-mail, without saving anything', function () {
    wazoConfig();
    fakeWazo([wazoUser('uuid-a', 'Alice', 'Martin', 'ALICE@ex.fr', '101'), wazoUser('uuid-b', 'Bruno')]);

    $this->get(POSTES)->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->component('admin/telephonie/extensions')
        ->where('error', null)->has('phoneUsers', 2)
        ->where('phoneUsers.0', ['id' => 'uuid-a', 'label' => 'Alice Martin (101)'])
        ->where('rows.0.name', 'Alice Martin')->where('rows.0.phone_user_id', null)->where('rows.0.suggested_id', 'uuid-a')
        ->missing('rows.0.email'));
    expect(PhoneExtension::query()->count())->toBe(0);
});

it('suggests nothing when two phone users share the e-mail', function () {
    wazoConfig();
    fakeWazo([wazoUser('uuid-a', 'Alice', null, 'alice@ex.fr'), wazoUser('uuid-b', 'Accueil', null, 'alice@ex.fr')]);

    $this->get(POSTES)->assertInertia(fn (AssertableInertia $p) => $p->where('rows.0.suggested_id', null));
});

it('links, changes then removes a phone user', function () {
    wazoConfig();
    fakeWazo([wazoUser('uuid-a', 'Alice', 'Martin'), wazoUser('uuid-b', 'Bruno')]);

    saveLinks([$this->admin->id => 'uuid-a'])->assertRedirect(POSTES)->assertSessionHasNoErrors();
    expect(PhoneExtension::query()->sole())->user_id->toBe($this->admin->id)->phone_user_id->toBe('uuid-a')->phone_name->toBe('Alice Martin');

    saveLinks([$this->admin->id => 'uuid-b'])->assertSessionHasNoErrors();
    expect(PhoneExtension::query()->sole()->phone_user_id)->toBe('uuid-b');

    saveLinks([$this->admin->id => null])->assertSessionHasNoErrors();
    expect(PhoneExtension::query()->count())->toBe(0);
});

it('swaps the phone users of two accounts', function () {
    wazoConfig();
    $other = userWithRole(Role::Commercial);
    fakeWazo([wazoUser('uuid-a', 'Alice'), wazoUser('uuid-b', 'Bruno')]);
    saveLinks([$this->admin->id => 'uuid-a', $other->id => 'uuid-b'])->assertSessionHasNoErrors();

    saveLinks([$this->admin->id => 'uuid-b', $other->id => 'uuid-a'])->assertSessionHasNoErrors();

    expect(PhoneExtension::query()->pluck('phone_user_id', 'user_id')->all())->toEqual([$this->admin->id => 'uuid-b', $other->id => 'uuid-a']);
});

it('refuses the same phone user twice, an unknown one and an unknown account', function () {
    wazoConfig();
    $other = userWithRole(Role::Commercial);
    fakeWazo([wazoUser('uuid-a', 'Alice')]);

    saveLinks([$this->admin->id => 'uuid-a', $other->id => 'uuid-a'])->assertSessionHasErrors('links');
    saveLinks([$this->admin->id => 'uuid-inconnu'])->assertSessionHasErrors('links');
    saveLinks(['01990000-0000-7000-8000-000000000000' => 'uuid-a'])->assertSessionHasErrors('links');
    expect(PhoneExtension::query()->count())->toBe(0);
});

it('takes back the phone user of a deactivated account', function () {
    wazoConfig();
    $gone = userWithRole(Role::Commercial);
    fakeWazo([wazoUser('uuid-a', 'Alice')]);
    saveLinks([$gone->id => 'uuid-a'])->assertSessionHasNoErrors();
    $gone->deactivate();

    $this->get(POSTES)->assertInertia(fn (AssertableInertia $p) => $p->has('rows', 1));
    saveLinks([$this->admin->id => 'uuid-a'])->assertSessionHasNoErrors();

    expect(PhoneExtension::query()->sole()->user_id)->toBe($this->admin->id);
});

it('keeps and reports a link whose phone user left the phone system', function () {
    wazoConfig();
    fakeWazo([wazoUser('uuid-a', 'Alice', 'Martin')]);
    saveLinks([$this->admin->id => 'uuid-a']);
    Http::swap((new Factory)->preventStrayRequests());
    fakeWazo([wazoUser('uuid-b', 'Bruno')]);

    $this->get(POSTES)->assertInertia(fn (AssertableInertia $p) => $p->where('rows.0.phone_user_id', 'uuid-a')->where('rows.0.phone_name', 'Alice Martin')->where('rows.0.missing', true));
    saveLinks([$this->admin->id => 'uuid-a'])->assertSessionHasNoErrors();
    expect(PhoneExtension::query()->sole()->phone_user_id)->toBe('uuid-a');
});

it('shows the links when Wazo does not answer, and refuses to save', function () {
    wazoConfig();
    fakeWazo([wazoUser('uuid-a', 'Alice', 'Martin')]);
    saveLinks([$this->admin->id => 'uuid-a']);
    Http::swap((new Factory)->preventStrayRequests());
    fakeWazo(over: [WAZO_URL.'/api/confd/1.1/users*' => Http::response('', 503)]);

    $this->get(POSTES)->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->where('error', 'Wazo est indisponible (HTTP 503).')
        ->where('rows.0.phone_name', 'Alice Martin')->where('rows.0.missing', false));
    saveLinks([$this->admin->id => null])->assertSessionHasErrors('links');
    expect(PhoneExtension::query()->count())->toBe(1);
});

it('asks to configure the connector first', function () {
    $this->get(POSTES)->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->where('error', 'Configurez d\'abord le connecteur Wazo.'));
});

it('is for who manages the connectors', function () {
    $this->actingAs(userWithRole(Role::Commercial));

    $this->get(POSTES)->assertForbidden();
    saveLinks([$this->admin->id => null])->assertForbidden();
});

it('suggests nothing when the phone user is already taken', function () {
    wazoConfig();
    $other = userWithRole(Role::Commercial);
    fakeWazo([wazoUser('uuid-a', 'Alice', null, 'alice@ex.fr')]);
    saveLinks([$other->id => 'uuid-a'])->assertSessionHasNoErrors();

    $this->get(POSTES)->assertInertia(fn (AssertableInertia $p) => $p->where('rows', fn ($rows) => collect($rows)->every(fn ($row) => $row['suggested_id'] === null)));
});

it('never undoes the link another administrator made since the page was opened', function () {
    wazoConfig();
    fakeWazo([wazoUser('uuid-a', 'Alice'), wazoUser('uuid-b', 'Bruno')]);
    saveLinks([$this->admin->id => 'uuid-a'])->assertSessionHasNoErrors();

    saveLinks([$this->admin->id => null], seen: [$this->admin->id => null])->assertSessionHasErrors('links');
    saveLinks([$this->admin->id => 'uuid-b'], seen: [$this->admin->id => null])->assertSessionHasErrors('links');

    expect(PhoneExtension::query()->sole()->phone_user_id)->toBe('uuid-a');
});

it('refuses the phone user of an active account left out of the saving', function () {
    wazoConfig();
    $other = userWithRole(Role::Commercial);
    fakeWazo([wazoUser('uuid-a', 'Alice')]);
    saveLinks([$other->id => 'uuid-a'])->assertSessionHasNoErrors();

    saveLinks([$this->admin->id => 'uuid-a'])->assertSessionHasErrors('links');

    expect(PhoneExtension::query()->sole()->user_id)->toBe($other->id);
});

it('does not call Wazo while the connector is off', function () {
    wazoConfig(enabled: false);
    fakeWazo([wazoUser('uuid-a', 'Alice')]);

    $this->get(POSTES)->assertInertia(fn (AssertableInertia $p) => $p->where('error', 'Activez d\'abord le connecteur Wazo.'));
    saveLinks([$this->admin->id => 'uuid-a'])->assertSessionHasErrors('links');
    Http::assertNothingSent();
});

it('never shows nor takes the links of another organisme', function () {
    wazoConfig();
    fakeWazo([wazoUser('uuid-a', 'Alice')]);
    saveLinks([$this->admin->id => 'uuid-a'])->assertSessionHasNoErrors();
    $here = tenant();

    inTenant(Tenant::factory()->create());
    expect(PhoneExtension::query()->count())->toBe(0);
    $elsewhere = User::factory()->create();
    wazoConfig();
    app(PhoneExtensions::class)->save([$elsewhere->id => ['from' => null, 'to' => 'uuid-a']]);
    expect(PhoneExtension::query()->sole()->user_id)->toBe($elsewhere->id);

    inTenant($here);
    expect(PhoneExtension::query()->sole()->user_id)->toBe($this->admin->id);
});
