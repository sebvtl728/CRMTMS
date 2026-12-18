<?php

use App\Modules\Core\Access\PermissionModel;
use App\Modules\Core\Access\Permissions;
use App\Modules\Core\Access\PermissionSync;
use App\Modules\Core\Access\Role;
use App\Modules\Core\Access\RoleCatalogue;
use App\Modules\Core\Access\RoleModel;
use App\Modules\Core\Access\Scopes;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Core\Users\User;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

require_once __DIR__.'/../../Admissions/Support/admissions.php';
require_once __DIR__.'/../../Admissions/Support/info-meetings.php';

const SPLIT_NEW_RIGHTS = [
    'admissions.info_meetings.view', 'admissions.info_meetings.manage', 'admissions.info_meetings.validate', 'admissions.positioning.manage', 'admissions.id_scan',
    'admissions.rqth.view', 'admissions.adaptation.view', 'admissions.interview_report.view',
    'settings.security', 'settings.mail_templates', 'settings.document_texts', 'settings.automation', 'settings.custom_fields', 'settings.gdpr', 'settings.sandbox',
    'crm.settings', 'sessions.settings', 'admissions.settings', 'finance.settings', 'marches.settings',
];

function splitRightsMigration(): object
{
    return require database_path('migrations/2027_02_23_000005_split_roles_rights.php');
}

/** A custom role « Accueil » holding $grants (right => scope or null). */
function splitCustomRole(array $grants): RoleModel
{
    $role = app(RoleCatalogue::class)->create('Accueil', false);
    $role->givePermissionTo(array_keys($grants));
    foreach ($grants as $permission => $scope) {
        if ($scope !== null) {
            DB::table(Scopes::TABLE)->insert(['tenant_id' => tenant()->id, 'role_id' => $role->id, 'permission' => $permission, 'scope' => $scope]);
        }
    }

    return $role;
}

function splitScope(RoleModel $role, string $permission): ?string
{
    return DB::table(Scopes::TABLE)->where('role_id', $role->id)->where('permission', $permission)->value('scope');
}

it('copies the scope of the old right onto every new right, custom roles included', function () {
    inTenant();
    splitRightsMigration()->down();
    $custom = splitCustomRole(['admissions.candidatures.view' => 'das', 'admissions.candidatures.update' => 'own']);

    splitRightsMigration()->up();
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $custom = $custom->fresh();

    expect($custom->hasPermissionTo('admissions.info_meetings.view'))->toBeTrue()
        ->and(splitScope($custom, 'admissions.info_meetings.view'))->toBe('das')
        ->and(splitScope($custom, 'admissions.info_meetings.manage'))->toBe('own')
        ->and(splitScope($custom, 'admissions.info_meetings.validate'))->toBe('own')
        ->and(splitScope($custom, 'admissions.positioning.manage'))->toBe('own')
        ->and($custom->hasPermissionTo('admissions.id_scan'))->toBeTrue()
        ->and(splitScope($custom, 'admissions.id_scan'))->toBeNull()
        ->and($custom->hasPermissionTo('admissions.rqth.view'))->toBeFalse();
});

it('follows the old right granted directly to a user', function () {
    inTenant();
    splitRightsMigration()->down();
    $user = chargeRelations();
    $user->givePermissionTo('settings.manage');

    splitRightsMigration()->up();
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    expect($user->fresh()->hasDirectPermission('settings.security'))->toBeTrue()
        ->and($user->fresh()->hasDirectPermission('marches.settings'))->toBeTrue();
});

it('records the new rights as offered for every role', function () {
    inTenant();
    splitRightsMigration()->down();
    splitRightsMigration()->up();

    foreach (SPLIT_NEW_RIGHTS as $right) {
        expect(DB::table(PermissionSync::TABLE)->where('permission', $right)->count(), $right)->toBe(RoleModel::query()->count());
    }
    $direction = RoleModel::forSystem(Role::Direction);
    $direction->revokePermissionTo('admissions.rqth.view');
    app(PermissionSync::class)->run();
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    expect($direction->fresh()->hasPermissionTo('admissions.rqth.view'))->toBeFalse();
});

it('retires settings.manage', function () {
    inTenant();
    splitRightsMigration()->down();
    expect(PermissionModel::query()->where('name', 'settings.manage')->count())->toBe(1);

    splitRightsMigration()->up();

    expect(PermissionModel::query()->where('name', 'settings.manage')->count())->toBe(0)
        ->and(Permissions::all())->not->toContain('settings.manage');
});

it('runs twice without change', function () {
    inTenant();
    splitRightsMigration()->down();
    splitCustomRole(['admissions.candidatures.view' => 'das']);
    splitRightsMigration()->up();
    $rows = fn () => [DB::table('role_has_permissions')->count(), DB::table(Scopes::TABLE)->count(), DB::table(PermissionSync::TABLE)->count()];
    $before = $rows();

    splitRightsMigration()->up();

    expect($rows())->toBe($before);
});

dataset('screens', [
    ['GET', '/admin/security', 'settings.manage'], ['GET', '/admin/mail-templates', 'settings.manage'],
    ['GET', '/admin/document-texts', 'settings.manage'], ['GET', '/admin/automation', 'settings.manage'],
    ['GET', '/admin/custom-fields', 'settings.manage'], ['GET', '/admin/crm-settings', 'settings.manage'],
    ['GET', '/admin/abandon-rule', 'settings.manage'], ['GET', '/admin/livret-apprentissage', 'settings.manage'],
    ['GET', '/finance/settings', 'settings.manage'], ['GET', '/admin/marches-settings', 'settings.manage'],
    ['GET', '/admissions/infos-collectives', 'admissions.candidatures.view'],
    ['GET', '/admissions/infos-collectives/create', 'admissions.candidatures.update'],
    ['GET', '/admissions/infos-collectives/{meeting}/edit', 'admissions.candidatures.update'],
    ['POST', '/admissions/infos-collectives/{meeting}/id-scan', 'admissions.candidatures.update'],
    ['GET', '/qualite/questionnaires', 'questionnaires.view'],
]);

it('keeps every screen of each role reachable exactly as before', function (string $method, string $url, string $old) {
    inTenant();
    adSetUp();
    splitRightsMigration()->down();
    $custom = splitCustomRole(['admissions.candidatures.view' => null, 'admissions.candidatures.update' => null, 'settings.manage' => null]);
    $users = collect(Role::cases())->mapWithKeys(fn (Role $role) => [$role->value => userWithRole($role, twoFactor: true)]);
    $accueil = User::factory()->create(['two_factor_confirmed_at' => now(), 'two_factor_secret' => 'JBSWY3DPEHPK3PXP']);
    $accueil->syncRoles([$custom]);
    $users['accueil'] = $accueil;
    $das = crmItem(ReferenceList::Das, 'Hôtellerie-restauration');
    $users->each(fn (User $u) => followDas($u, $das));
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    // Held before (the retired settings.manage is out of the gate's catalogue: read the rows).
    $before = $users->map(fn (User $u) => $u->fresh()->getAllPermissions()->pluck('name')->contains($old));

    splitRightsMigration()->up();
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $url = str_replace('{meeting}', imMeeting()->id, $url);

    foreach ($users as $key => $user) {
        $status = $this->actingAs($user->fresh())->json($method, $url)->getStatusCode();
        expect($status < 400, "{$key} {$method} {$url} ({$status})")->toBe($before[$key]);
    }
})->with('screens');
