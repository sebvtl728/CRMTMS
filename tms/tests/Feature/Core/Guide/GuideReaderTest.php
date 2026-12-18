<?php

use App\Modules\Core\Access\AccessScope;
use App\Modules\Core\Access\Role;
use App\Modules\Core\Access\RoleCatalogue;
use App\Modules\Core\Access\RoleMatrix;
use App\Modules\Core\Access\RoleModel;
use App\Modules\Core\Access\Scopes;
use App\Modules\Core\Guide\GuideReader;
use App\Modules\Core\Guide\RoleGuideReader;
use App\Modules\Core\Guide\UserGuide;
use App\Modules\Core\Guide\UserGuideReader;
use App\Modules\Core\Users\User;
use Illuminate\Support\Facades\DB;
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
    expect((new UserGuideReader(chargeRelations()))->roleLabel())->toBe(Role::ChargeRelations->label())
        ->and((new UserGuideReader(userWithRole(Role::Commercial)))->roleLabel())->toBe('Admin (bureau)');
});

it('tells a trainer-only reader by its rights, for the role and its user alike', function () {
    $formateur = userWithRole(Role::Formateur);
    $charge = chargeRelations();
    Scopes::forget();
    $role = fn (Role $r) => RoleModel::query()->where('name', $r->value)->sole();

    expect((new RoleGuideReader($role(Role::Formateur)))->trainerOnly())->toBeTrue()
        ->and((new UserGuideReader($formateur))->trainerOnly())->toBeTrue()
        ->and((new RoleGuideReader($role(Role::ChargeRelations)))->trainerOnly())->toBeFalse()
        ->and((new RoleGuideReader($role(Role::Commercial)))->trainerOnly())->toBeFalse()
        ->and((new UserGuideReader($charge))->trainerOnly())->toBeFalse();
});

it('is no longer trainer-only once a role holds a right beyond its séances', function () {
    $role = guideCustomRole('Formateur et catalogue', ['sessions.seances.view', 'catalogue.view']);
    app(RoleMatrix::class)->setScope($role, 'sessions.seances.view', AccessScope::Trainer);

    expect((new RoleGuideReader($role))->trainerOnly())->toBeFalse();

    $role->revokePermissionTo('catalogue.view');
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    expect((new RoleGuideReader($role->fresh()))->trainerOnly())->toBeTrue();
});

it('reads a stored scope the right does not offer as « Ses fiches », like the user', function () {
    $role = guideCustomRole('Ancien formateur', ['crm.fiches.view']);
    DB::table(Scopes::TABLE)->insert(['tenant_id' => tenant()->id, 'role_id' => $role->id, 'permission' => 'crm.fiches.view', 'scope' => AccessScope::Trainer->value]);

    expect((new RoleGuideReader($role))->scope('crm.fiches.view'))->toBe(AccessScope::Own);
});

/** @return list<string> keys of the real guide sections $reader sees */
function guideKeysFor(GuideReader $reader): array
{
    return collect(UserGuide::for($reader))->flatMap(fn ($c) => $c['sections'])->map(fn ($s) => $s['section']->key)->all();
}

it('keeps a trainer on his own menu: his follow-up calls, never the commercial screens', function () {
    $formateur = guideKeysFor(new UserGuideReader(userWithRole(Role::Formateur)));
    $charge = guideKeysFor(new UserGuideReader(chargeRelations()));

    expect($formateur)->toContain('crm.activities.trainer', 'sessions.planning.mine')
        ->not->toContain('core.start.todo')->not->toContain('crm.activities.read')->not->toContain('crm.activities.write')->not->toContain('crm.activities.report')
        ->and($charge)->toContain('crm.activities.read', 'crm.activities.write', 'crm.activities.report')
        ->not->toContain('crm.activities.trainer');
});

it('shows « Mon planning » to whoever sees séances, whatever the scope', function () {
    expect(guideKeysFor(new UserGuideReader(userWithPermissions(['sessions.seances.view']))))->toContain('sessions.planning.mine');
});

it('shows the backups procedure to the backups managers only', function () {
    expect(guideKeysFor(new UserGuideReader(admin(twoFactor: true))))->toContain('core.admin.backups')
        ->and(guideKeysFor(new UserGuideReader(chargeRelations())))->not->toContain('core.admin.backups');
});

it('shows the backups procedure with « Gérer les sauvegardes », not with « Gérer les paramètres » alone', function () {
    expect(guideKeysFor(new UserGuideReader(userWithPermissions(['backups.manage']))))->toContain('core.admin.backups')
        ->and(guideKeysFor(new UserGuideReader(userWithPermissions(['settings.security']))))->not->toContain('core.admin.backups');
});
