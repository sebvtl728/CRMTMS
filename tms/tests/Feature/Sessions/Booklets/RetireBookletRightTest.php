<?php

use App\Modules\Core\Access\AccessScope;
use App\Modules\Core\Access\PermissionModel;
use App\Modules\Core\Access\Permissions as CorePermissions;
use App\Modules\Core\Access\PermissionSync;
use App\Modules\Core\Access\Role;
use App\Modules\Core\Access\RoleCatalogue;
use App\Modules\Core\Access\RoleModel;
use App\Modules\Core\Access\Scopes;
use App\Modules\Sessions\Permissions;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

require_once __DIR__.'/../Support/planning.php';

beforeEach(function () {
    plSetUp();
});

const RB_OLD = 'admissions.booklet.manage';

/** As before the migration: the former right exists, held by a role with a scope. */
function rbOldRight(RoleModel $role, ?string $scope): void
{
    PermissionModel::findOrCreate(RB_OLD, 'web');
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $role->givePermissionTo(RB_OLD);
    if ($scope !== null) {
        DB::table(Scopes::TABLE)->insert(['tenant_id' => tenant()->id, 'role_id' => $role->id, 'permission' => RB_OLD, 'scope' => $scope]);
    }
    DB::table(PermissionSync::TABLE)->insertOrIgnore(['tenant_id' => tenant()->id, 'role' => $role->name, 'permission' => RB_OLD]);
}

function rbMigration(): object
{
    return require database_path('migrations/2027_02_07_000001_retire_apprenticeship_booklet_right.php');
}

it('gives the new right, with the same scope, to a custom role holding only the former one, then retires the former right', function () {
    $custom = app(RoleCatalogue::class)->create('Tuteurs pédagogiques', false);
    rbOldRight($custom, 'das');
    // A role holding both keeps its own scope of the new right.
    $das = RoleModel::query()->where('name', Role::ResponsableDas->value)->sole();
    rbOldRight($das, 'own');
    // A user holding the former right directly.
    $user = userWithPermissions([]);
    $user->givePermissionTo(RB_OLD);

    rbMigration()->up();
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    Scopes::forget();

    expect(DB::table(Scopes::TABLE)->where('role_id', $custom->id)->where('permission', Permissions::BOOKLETS_MANAGE)->value('scope'))->toBe('das')
        ->and($custom->fresh()->hasPermissionTo(Permissions::BOOKLETS_MANAGE))->toBeTrue()
        ->and(Scopes::of(userWithRole(Role::ResponsableDas), Permissions::BOOKLETS_MANAGE))->toBe(AccessScope::Das)
        ->and($user->fresh()->hasDirectPermission(Permissions::BOOKLETS_MANAGE))->toBeTrue()
        ->and(Scopes::of(userWithRole(Role::Formateur), Permissions::BOOKLETS_MANAGE))->toBe(AccessScope::Trainer)
        // The former right is gone, everywhere.
        ->and(DB::table('permissions')->where('name', RB_OLD)->exists())->toBeFalse()
        ->and(DB::table(Scopes::TABLE)->where('permission', RB_OLD)->exists())->toBeFalse()
        ->and(DB::table(PermissionSync::TABLE)->where('permission', RB_OLD)->exists())->toBeFalse();

    // Twice: nothing changes; the sync never brings it back.
    rbMigration()->up();
    PermissionSync::run();
    expect(DB::table('permissions')->where('name', RB_OLD)->exists())->toBeFalse()
        ->and(in_array(RB_OLD, CorePermissions::all(), true))->toBeFalse();
});

it('lets a role with only the new right reach the former addresses of the apprenticeship booklet', function () {
    $user = userWithPermissions([Permissions::BOOKLETS_MANAGE]);

    $this->actingAs($user)->get('/admissions/livret')->assertStatus(301)->assertRedirect('/livrets?partie=entreprise');
});
