<?php

use App\Modules\Core\Access\AccessScope;
use App\Modules\Core\Access\Permissions;
use App\Modules\Core\Access\Role;
use App\Modules\Core\Access\RoleCatalogue;
use App\Modules\Core\Access\RoleMatrix;
use App\Modules\Core\Access\RoleModel;
use App\Modules\Core\Access\Scopes;
use App\Modules\Core\Access\ScreenModule;
use App\Modules\Core\Audit\AuditLog;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

function moduleRole(string $label = 'Accueil'): RoleModel
{
    tenant();

    return app(RoleCatalogue::class)->create($label, false);
}

function moduleRights(RoleModel $role, ScreenModule $module): array
{
    $all = collect(Permissions::groupsOf($module))->flatten()->all();

    return array_values(array_intersect(RoleMatrix::granted($role->fresh()), $all));
}

function roleScope(RoleModel $role, string $permission): ?string
{
    return DB::table(Scopes::TABLE)->where('role_id', $role->id)->where('permission', $permission)->value('scope');
}

it('grants the prerequisite with a right', function () {
    $role = moduleRole();

    $changed = app(RoleMatrix::class)->set($role, 'admissions.id_scan', true);

    expect($changed)->toEqualCanonicalizing(['admissions.id_scan', 'admissions.info_meetings.view'])
        ->and(RoleMatrix::granted($role->fresh()))->toContain('admissions.info_meetings.view');
});

it('revokes the dependents with their prerequisite', function () {
    $role = moduleRole();
    $matrix = app(RoleMatrix::class);
    foreach (['admissions.info_meetings.manage', 'admissions.info_meetings.validate', 'admissions.id_scan'] as $p) {
        $matrix->set($role, $p, true);
    }

    $changed = $matrix->set($role, 'admissions.info_meetings.view', false);

    expect($changed)->toEqualCanonicalizing(['admissions.info_meetings.view', 'admissions.info_meetings.manage', 'admissions.info_meetings.validate', 'admissions.id_scan'])
        ->and(RoleMatrix::granted($role->fresh()))->not->toContain('admissions.id_scan');
});

it('enables a whole module with the default scopes of a system role', function () {
    tenant();
    $role = RoleModel::forSystem(Role::ResponsableDas);
    $matrix = app(RoleMatrix::class);
    $matrix->setModule($role, ScreenModule::Formations, false);
    expect(moduleRights($role, ScreenModule::Formations))->toBe([]);

    $matrix->setModule($role, ScreenModule::Formations, true);

    $all = collect(Permissions::groupsOf(ScreenModule::Formations))->flatten()->reject(fn ($p) => in_array($p, Permissions::LOCKED, true))->sort()->values()->all();
    expect(collect(moduleRights($role, ScreenModule::Formations))->sort()->values()->all())->toBe($all)
        ->and(roleScope($role, 'admissions.candidatures.view'))->toBe('das');
});

it('enables a module on a custom role with « Ses DAS »', function () {
    $role = moduleRole();

    app(RoleMatrix::class)->setModule($role, ScreenModule::Formations, true);

    foreach (collect(Permissions::groupsOf(ScreenModule::Formations))->flatten() as $permission) {
        if (Permissions::isScoped($permission)) {
            expect(roleScope($role, $permission), $permission)->toBe('das');
        }
    }
});

it('keeps the scope of a right already granted', function () {
    $role = moduleRole();
    $matrix = app(RoleMatrix::class);
    $matrix->set($role, 'crm.quotes.view', true);
    $matrix->setScope($role, 'crm.quotes.view', AccessScope::Own);

    $matrix->setModule($role, ScreenModule::Crm, true);

    expect(roleScope($role, 'crm.quotes.view'))->toBe('own');
});

it('disables one module only', function () {
    tenant();
    $role = RoleModel::forSystem(Role::Formateur);

    app(RoleMatrix::class)->setModule($role, ScreenModule::Crm, false);

    $granted = RoleMatrix::granted($role->fresh());
    expect(collect($granted)->filter(fn ($p) => str_starts_with($p, 'crm.activities'))->all())->toBe([])
        ->and($granted)->toContain('sessions.seances.view');
});

it('never moves a locked right', function () {
    $role = moduleRole();
    $matrix = app(RoleMatrix::class);

    $matrix->setModule($role, ScreenModule::Admin, true);
    expect(RoleMatrix::granted($role->fresh()))->not->toContain(...Permissions::LOCKED);

    $empty = moduleRole('Vide');
    expect($matrix->setModule($empty, ScreenModule::Admin, false))->toBe([]);
});

it('refuses the administrator role', function () {
    tenant();
    app(RoleMatrix::class)->setModule(RoleModel::forSystem(Role::AdminOrganisme), ScreenModule::Crm, false);
})->throws(AccessDeniedHttpException::class);

it('refuses the administrator role and an unknown module over HTTP', function () {
    $this->actingAs(admin(twoFactor: true));
    $admin = RoleModel::forSystem(Role::AdminOrganisme);
    $custom = moduleRole();

    $this->post(route('admin.roles.module', [$admin->id, 'crm']), ['enabled' => true])->assertForbidden();
    $this->post("/admin/roles/{$custom->id}/modules/compta", ['enabled' => true])->assertNotFound();
});

it('switches a module over HTTP with a French status and one audit line', function () {
    $this->actingAs(admin(twoFactor: true));
    $custom = moduleRole();

    $this->post(route('admin.roles.module', [$custom->id, 'formations']), ['enabled' => true])->assertRedirect()
        ->assertSessionHas('status', fn (string $status) => str_starts_with($status, 'Module Formations activé pour le rôle Accueil : '));

    expect(AuditLog::query()->where('event', 'roles.module_enabled')->count())->toBe(1);
    $this->post(route('admin.roles.module', [$custom->id, 'formations']), [])->assertSessionHasErrors(['enabled' => 'Indiquez si le module est activé.']);
});
