<?php

use App\Modules\Core\Access\Role;
use App\Modules\Core\Access\RoleModel;
use App\Modules\Core\Access\RoleSeeder;
use App\Modules\Core\Audit\AuditLog;
use App\Modules\Core\Guide\GuideSection;
use App\Modules\Core\Guide\GuideSettings;
use App\Modules\Core\Guide\SendUserGuide;
use App\Modules\Core\Guide\UserGuide;
use App\Modules\Core\Tenancy\Tenant;
use App\Modules\Core\Tenancy\TenantContext;
use App\Modules\Core\Users\Invitation;
use App\Modules\Core\Users\User;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;

beforeEach(function () {
    tenant();
    Queue::fake();
    config(['guide.path' => base_path('tests/Fixtures/guide')]);
    $this->realSections = withoutGuideSections();
    UserGuide::register(new GuideSection('test.general', 'Général', 'Prise en main', 1, 'simple.md'));
    UserGuide::register(new GuideSection('test.quotes', 'Devis', 'Les devis', 1, 'simple.md', ['crm.quotes.view']));
    UserGuide::register(new GuideSection('test.quotes-edit', 'Devis', 'Modifier les devis', 2, 'simple.md', ['crm.quotes.update']));
});

afterEach(function () {
    foreach (['test.general', 'test.quotes', 'test.quotes-edit'] as $key) {
        UserGuide::forget($key);
    }
    restoreGuideSections($this->realSections);
});

function customRoleWith(array $permissions): RoleModel
{
    $role = RoleModel::create(['name' => 'custom_'.Str::uuid7(), 'guard_name' => RoleSeeder::GUARD, 'label' => 'Rôle devis']);
    $role->givePermissionTo($permissions);

    return $role;
}

function userOfRole(RoleModel $role, array $attributes = []): User
{
    $user = User::factory()->create($attributes);
    $user->syncRoles([$role]);

    return $user->fresh();
}

it('is reserved to users.manage', function () {
    $user = chargeRelations(twoFactor: true);
    $other = User::factory()->create();
    $role = RoleModel::forSystem(Role::ChargeRelations);

    $this->actingAs($user)->get('/admin/guide')->assertForbidden();
    $this->put('/admin/guide/settings', ['welcome' => 'x'])->assertForbidden();
    $this->post("/admin/guide/users/{$other->id}")->assertForbidden();
    $this->post("/admin/guide/roles/{$role->id}")->assertForbidden();
});

it('previews a role from its permissions', function () {
    $role = customRoleWith(['crm.quotes.view']);

    $this->actingAs(admin(twoFactor: true))->get("/admin/guide?role={$role->id}")->assertOk()
        ->assertInertia(fn (AssertableInertia $p) => $p->component('admin/guide/index')
            ->where('preview.banner', 'Aperçu : documentation du rôle Rôle devis')
            ->where('preview.document.role', 'Rôle devis')
            ->where('preview.document.chapters', fn ($chapters) => collect($chapters)->flatMap(fn ($c) => collect($c['sections'])->pluck('key'))->sort()->values()->all() === ['test.general', 'test.quotes'])
            ->has('roles')
            ->has('users')
            ->where('settings.welcome', ''));
});

it('previews a user', function () {
    $user = userOfRole(customRoleWith(['crm.quotes.update']), ['name' => 'Léa Durand']);

    $this->actingAs(admin(twoFactor: true))->get("/admin/guide?user={$user->id}")->assertOk()
        ->assertInertia(fn (AssertableInertia $p) => $p
            ->where('preview.banner', 'Aperçu : documentation de Léa Durand')
            ->where('preview.document.chapters', fn ($chapters) => collect($chapters)->flatMap(fn ($c) => collect($c['sections'])->pluck('key'))->contains('test.quotes-edit')));
});

it('lists the roles with their active users', function () {
    $role = customRoleWith(['crm.quotes.view']);
    userOfRole($role);
    userOfRole($role)->deactivate();

    $this->actingAs(admin(twoFactor: true))->get('/admin/guide')->assertOk()
        ->assertInertia(fn (AssertableInertia $p) => $p->where('preview', null)
            ->where('roles', fn ($roles) => collect($roles)->firstWhere('id', $role->id)['active_users'] === 1));
});

it('sends to one active user', function () {
    $admin = admin(twoFactor: true);
    $user = User::factory()->create();

    $this->actingAs($admin)->post("/admin/guide/users/{$user->id}")->assertRedirect('/admin/guide')->assertSessionHas('status', '1 e-mail(s) mis en file.');

    Queue::assertPushed(SendUserGuide::class, 1);
    $audit = AuditLog::query()->where('event', 'guide.sent')->sole();
    expect($audit->new_values['recipient_user_id'])->toBe($user->id)->and($audit->user_id)->toBe($admin->id);
});

it('refuses a deactivated user', function () {
    $user = User::factory()->create();
    $user->deactivate();

    $this->actingAs(admin(twoFactor: true))->post("/admin/guide/users/{$user->id}")->assertSessionHasErrors(['user' => 'Ce compte est désactivé.']);

    Queue::assertNothingPushed();
    expect(AuditLog::query()->where('event', 'guide.sent')->count())->toBe(0);
});

it('sends to the active users of a role only', function () {
    $role = customRoleWith(['crm.quotes.view']);
    userOfRole($role);
    userOfRole($role);
    userOfRole($role)->deactivate();
    Invitation::issue('nouveau@example.test', 'Nouveau', $role);

    $this->actingAs(admin(twoFactor: true))->post("/admin/guide/roles/{$role->id}")->assertSessionHas('status', '2 e-mail(s) mis en file.');

    Queue::assertPushed(SendUserGuide::class, 2);
    expect(AuditLog::query()->where('event', 'guide.sent')->sole()->new_values)->toMatchArray(['role_id' => $role->id, 'count' => 2]);
});

it('refuses a role without active user', function () {
    $role = customRoleWith(['crm.quotes.view']);

    $this->actingAs(admin(twoFactor: true))->post("/admin/guide/roles/{$role->id}")->assertSessionHasErrors(['role' => 'Aucun utilisateur actif n\'a ce rôle.']);

    Queue::assertNothingPushed();
});

it('cannot send to a user of another organisme', function () {
    $foreign = userIn(Tenant::factory()->create());
    $admin = admin(twoFactor: true);

    $this->actingAs($admin)->post("/admin/guide/users/{$foreign->id}")->assertNotFound();
    Queue::assertNothingPushed();
});

it('saves the settings and audits it', function () {
    $this->actingAs(admin(twoFactor: true))->put('/admin/guide/settings', ['welcome' => 'Bienvenue chez nous', 'contact' => 'Marie, poste 12'])
        ->assertRedirect('/admin/guide')->assertSessionHas('status');

    expect(GuideSettings::get())->toBe(['welcome' => 'Bienvenue chez nous', 'contact' => 'Marie, poste 12']);
    $audit = AuditLog::query()->where('event', 'guide.settings.updated')->sole();
    expect($audit->new_values['changed'])->toBe(['welcome', 'contact'])->and(json_encode($audit->new_values))->not->toContain('Marie');
});

it('refuses texts that are too long', function () {
    $this->actingAs(admin(twoFactor: true))->put('/admin/guide/settings', ['welcome' => str_repeat('a', 2001)])
        ->assertSessionHasErrors(['welcome' => '2 000 caractères au plus.']);
    expect(GuideSettings::get()['welcome'])->toBe('');
});

it('goes back to the page that sent', function () {
    $user = User::factory()->create();

    $this->actingAs(admin(twoFactor: true))->from('/admin/users')->post("/admin/guide/users/{$user->id}")->assertRedirect('/admin/users');
});

it('cannot send to a role of another organisme', function () {
    $foreign = Tenant::factory()->create();
    $role = app(TenantContext::class)->run($foreign, fn () => customRoleWith(['crm.quotes.view']));

    $this->actingAs(admin(twoFactor: true))->post("/admin/guide/roles/{$role->id}")->assertNotFound();
    Queue::assertNothingPushed();
});

it('answers 404 to a malformed preview identifier', function () {
    $this->actingAs(admin(twoFactor: true))->get('/admin/guide?role=pas-un-uuid')->assertNotFound();
    $this->get('/admin/guide?user=pas-un-uuid')->assertNotFound();
});
