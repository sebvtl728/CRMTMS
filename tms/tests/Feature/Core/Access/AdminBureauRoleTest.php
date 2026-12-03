<?php

use App\Modules\Core\Access\AccessScope;
use App\Modules\Core\Access\Permissions;
use App\Modules\Core\Access\PermissionSync;
use App\Modules\Core\Access\Role;
use App\Modules\Core\Access\RoleModel;
use App\Modules\Core\Access\Scopes;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/**
 * « Admin (bureau) » (2026-12-01) replaces « Commercial »: same technical name
 * (roles.name = commercial), the direction's default rights and scopes, 2FA
 * left to the administrator.
 */
function adminBureauMigration(): object
{
    return require database_path('migrations/2027_02_09_000001_align_admin_bureau_on_direction.php');
}

/**
 * @return list<string>
 */
function rightsOf(Role $role): array
{
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    return RoleModel::forSystem($role)->permissions()->pluck('name')->sort()->values()->all();
}

/**
 * @return array<string, string> permission => scope (rows only)
 */
function scopeRowsOf(Role $role): array
{
    return DB::table(Scopes::TABLE)->where('role_id', RoleModel::forSystem($role)->getKey())->orderBy('permission')->pluck('scope', 'permission')->all();
}

it('shows the commercial role as « Admin (bureau) », name unchanged, 2FA not forced', function () {
    inTenant();
    $role = RoleModel::forSystem(Role::Commercial);

    expect(Role::Commercial->value)->toBe('commercial')
        ->and(Role::Commercial->label())->toBe('Admin (bureau)')
        ->and($role->label())->toBe('Admin (bureau)')
        ->and($role->requires2fa())->toBeFalse();
});

it('gives « Admin (bureau) » the direction default rights and scopes', function () {
    expect(Permissions::defaultsFor(Role::Commercial))->toEqualCanonicalizing(Permissions::defaultsFor(Role::Direction))
        ->and(Permissions::defaultScopesFor(Role::Commercial))->toEqual(Permissions::defaultScopesFor(Role::Direction));

    inTenant();
    expect(rightsOf(Role::Commercial))->toBe(rightsOf(Role::Direction))
        ->and(scopeRowsOf(Role::Commercial))->toBe(scopeRowsOf(Role::Direction));
});

it('completes an installed role without removing anything, then the sync grants nothing more', function () {
    $tenant = inTenant();
    $commercial = RoleModel::forSystem(Role::Commercial);
    $direction = RoleModel::forSystem(Role::Direction);

    // As before: the former commercial matrix, customised by an administrator.
    $commercial->syncPermissions(['crm.fiches.view', 'crm.fiches.update', 'crm.revenue.view', 'crm.import']);
    DB::table(Scopes::TABLE)->where('role_id', $commercial->getKey())->delete();
    DB::table(Scopes::TABLE)->insert([
        ['tenant_id' => $tenant->id, 'role_id' => $commercial->getKey(), 'permission' => 'crm.fiches.view', 'scope' => AccessScope::Own->value],
        ['tenant_id' => $tenant->id, 'role_id' => $commercial->getKey(), 'permission' => 'crm.fiches.update', 'scope' => AccessScope::Own->value],
        ['tenant_id' => $tenant->id, 'role_id' => $commercial->getKey(), 'permission' => 'crm.revenue.view', 'scope' => AccessScope::Own->value],
    ]);
    DB::table(PermissionSync::TABLE)->where('role', 'commercial')->delete();
    DB::table(PermissionSync::TABLE)->insert(array_map(fn ($p) => ['tenant_id' => $tenant->id, 'role' => 'commercial', 'permission' => $p], ['crm.fiches.view', 'crm.fiches.update', 'crm.revenue.view', 'crm.import', 'crm.merge']));
    // The direction's own matrix, customised too: one right removed, one scope narrowed.
    $direction->revokePermissionTo('crm.gdpr');
    DB::table(Scopes::TABLE)->insert(['tenant_id' => $tenant->id, 'role_id' => $direction->getKey(), 'permission' => 'crm.quotes.view', 'scope' => AccessScope::Das->value]);

    adminBureauMigration()->up();
    adminBureauMigration()->up(); // idempotent
    PermissionSync::forTenant($tenant);
    Scopes::forget();

    $rights = rightsOf(Role::Commercial);
    expect($rights)->toContain(...rightsOf(Role::Direction))
        ->and($rights)->toContain('crm.fiches.update', 'crm.import') // kept
        ->and($rights)->not->toContain('crm.merge') // removed before, never offered again
        ->and($rights)->not->toContain('crm.gdpr') // the direction does not hold it
        ->and($rights)->not->toContain(...Permissions::LOCKED);

    $scopes = scopeRowsOf(Role::Commercial);
    expect($scopes)->not->toHaveKey('crm.fiches.view') // widened to « Tout » as the direction
        ->and($scopes)->not->toHaveKey('crm.revenue.view')
        ->and($scopes['crm.fiches.update'])->toBe('own') // the direction does not hold it: unchanged
        ->and($scopes['crm.quotes.view'])->toBe('das'); // the direction's narrower scope
});
