<?php

use App\Modules\Core\Access\AccessScope;
use App\Modules\Core\Access\Role;
use App\Modules\Core\Access\RoleModel;
use App\Modules\Core\Access\Scopes;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/**
 * 2026-12-13 (UX audit): the « Chargé de relations » issues the documents
 * of the dossiers it sees. Installed organismes get the right by migration,
 * with the scope of « Consulter les documents ».
 */
function chargeIssuesDocumentsMigration(): object
{
    return require database_path('migrations/2027_02_20_000005_grant_documents_manage_to_charge.php');
}

function chargeRole(): RoleModel
{
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    return RoleModel::forSystem(Role::ChargeRelations);
}

it('grants an installed charge role the right to issue documents with its view scope', function () {
    $tenant = inTenant();
    $role = chargeRole();
    $role->revokePermissionTo('documents.manage');
    DB::table(Scopes::TABLE)->where('role_id', $role->getKey())->where('permission', 'documents.manage')->delete();
    DB::table(Scopes::TABLE)->where('role_id', $role->getKey())->where('permission', 'documents.view')->update(['scope' => AccessScope::Das->value]);

    chargeIssuesDocumentsMigration()->up();

    expect(chargeRole()->hasPermissionTo('documents.manage'))->toBeTrue()
        ->and(DB::table(Scopes::TABLE)->where('role_id', $role->getKey())->where('permission', 'documents.manage')->value('scope'))->toBe('das')
        ->and(DB::table('role_permission_defaults_applied')->where('tenant_id', $tenant->id)->where('role', 'charge_relations')->where('permission', 'documents.manage')->exists())->toBeTrue();
});

it('leaves a charge role that may not see the documents without the right', function () {
    inTenant();
    $role = chargeRole();
    $role->revokePermissionTo('documents.manage');
    $role->revokePermissionTo('documents.view');

    chargeIssuesDocumentsMigration()->up();

    expect(chargeRole()->hasPermissionTo('documents.manage'))->toBeFalse();
});

it('lets a charge user issue the documents of its own dossiers', function () {
    inTenant();
    $user = userWithRole(Role::ChargeRelations);

    expect($user->can('documents.manage'))->toBeTrue();
});
