<?php

use App\Modules\Core\Access\PermissionModel;
use App\Modules\Core\Access\PermissionSync;
use App\Modules\Core\Access\Role;
use App\Modules\Core\Access\RoleCatalogue;
use App\Modules\Core\Access\RoleModel;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

function backupsPermissionMigration(): object
{
    return require database_path('migrations/2027_02_13_000001_add_backups_manage_permission.php');
}

it('gives « Gérer les sauvegardes » to every role and user that could open the backups page', function () {
    inTenant();
    backupsPermissionMigration()->down();
    // settings.manage left the catalogue (split per screen): recreate it as an older install had it.
    PermissionModel::findOrCreate('settings.manage', 'web');
    RoleModel::forSystem(Role::AdminOrganisme)->givePermissionTo('settings.manage');
    $custom = app(RoleCatalogue::class)->create('Responsable informatique', false);
    $custom->givePermissionTo('settings.manage');
    $none = app(RoleCatalogue::class)->create('Accueil', false);
    $none->givePermissionTo('audit.view');
    $direct = chargeRelations();
    $direct->givePermissionTo('settings.manage');

    backupsPermissionMigration()->up();
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    expect(RoleModel::forSystem(Role::AdminOrganisme)->fresh()->hasPermissionTo('backups.manage'))->toBeTrue()
        ->and($custom->fresh()->hasPermissionTo('backups.manage'))->toBeTrue()
        ->and($none->fresh()->hasPermissionTo('backups.manage'))->toBeFalse()
        ->and(RoleModel::forSystem(Role::Direction)->fresh()->hasPermissionTo('backups.manage'))->toBeFalse()
        ->and($direct->fresh()->hasDirectPermission('backups.manage'))->toBeTrue()
        ->and(DB::table(PermissionSync::TABLE)->where('permission', 'backups.manage')->count())->toBe(RoleModel::query()->count());

    // Run again: nothing changes, nothing fails.
    backupsPermissionMigration()->up();
    expect(PermissionModel::query()->where('name', 'backups.manage')->count())->toBe(1);
});
