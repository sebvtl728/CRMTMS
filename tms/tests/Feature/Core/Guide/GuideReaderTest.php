<?php

use App\Modules\Core\Access\AccessScope;
use App\Modules\Core\Access\Role;
use App\Modules\Core\Access\RoleCatalogue;
use App\Modules\Core\Access\RoleMatrix;
use App\Modules\Core\Access\RoleModel;
use App\Modules\Core\Access\Scopes;
use App\Modules\Core\Guide\RoleGuideReader;
use App\Modules\Core\Guide\UserGuideReader;
use App\Modules\Core\Users\User;
use Spatie\Permission\PermissionRegistrar;

function guideCustomRole(string $label, array $permissions): RoleModel
{
    tenant();
    $role = app(RoleCatalogue::class)->create($label, false);
    $role->givePermissionTo($permissions);
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    return $role;
}

it('reads the rights and scope of a role and of its user alike', function () {
    $role = guideCustomRole('Suivi DAS', ['crm.fiches.view', 'catalogue.view']);
    app(RoleMatrix::class)->setScope($role, 'crm.fiches.view', AccessScope::Das);

    $user = User::factory()->create();
    $user->syncRoles([$role]);
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    Scopes::forget();
    $user = $user->fresh();

    foreach ([new RoleGuideReader($role), new UserGuideReader($user)] as $reader) {
        expect($reader->holds('crm.fiches.view'))->toBeTrue()
            ->and($reader->scope('crm.fiches.view'))->toBe(AccessScope::Das)
            ->and($reader->holds('crm.export'))->toBeFalse()
            ->and($reader->scope('crm.export'))->toBeNull()
            ->and($reader->roleLabel())->toBe('Suivi DAS');
    }
});

it('gives all when a scoped right has no scope row, and null for an unscoped right', function () {
    $role = guideCustomRole('Large', ['crm.fiches.view', 'catalogue.view']);

    $reader = new RoleGuideReader($role);
    expect($reader->scope('crm.fiches.view'))->toBe(AccessScope::All)
        ->and($reader->scope('catalogue.view'))->toBeNull()
        ->and($reader->holds('catalogue.view'))->toBeTrue();

    $user = User::factory()->create();
    $user->syncRoles([$role]);
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    Scopes::forget();
    $userReader = new UserGuideReader($user->fresh());
    expect($userReader->scope('crm.fiches.view'))->toBe(AccessScope::All)
        ->and($userReader->scope('catalogue.view'))->toBeNull();
});

it('labels the role of a system user', function () {
    expect((new UserGuideReader(commercial()))->roleLabel())->toBe(Role::Commercial->label());
});
