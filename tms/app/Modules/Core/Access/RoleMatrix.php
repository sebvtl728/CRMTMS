<?php

namespace App\Modules\Core\Access;

use App\Exceptions\UserFacingHttpException;
use App\Modules\Core\Audit\AuditRecorder;
use App\Modules\Core\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * The permissions of each role of the current organisme, changed from the
 * « Rôles et droits » screen. The administrator's role is never changed, and
 * the LOCKED permissions are never granted nor revoked here. Each change is
 * journaled (role, permission: no personal data) and drops the organisme's
 * cached permissions, so users see it at their next request.
 *
 * A right removed here stays removed: PermissionSync only grants a default
 * once (role_permission_defaults_applied).
 */
final class RoleMatrix
{
    public function __construct(private readonly AuditRecorder $audit, private readonly TenantContext $tenants) {}

    public static function editable(RoleModel $role): bool
    {
        return ! $role->isAdmin();
    }

    /**
     * @return list<string> sorted
     */
    public static function granted(RoleModel $role): array
    {
        return $role->permissions()->pluck('name')->sort()->values()->all();
    }

    /**
     * The default permissions of a system role; none for a custom role.
     *
     * @return list<string>
     */
    public static function defaults(RoleModel $role): array
    {
        $system = $role->systemRole();

        return $system === null ? [] : Permissions::defaultsFor($system);
    }

    /**
     * Grants or revokes one right. Granting also grants its prerequisite
     * (Permissions::requires) when missing; revoking also revokes every held
     * right that depends on it. One audit line per changed right.
     *
     * @return list<string> every right actually changed
     */
    public function set(RoleModel $model, string $permission, bool $granted): array
    {
        self::guard($model, $permission);

        $changed = DB::transaction(function () use ($model, $permission, $granted): array {
            $held = RoleMatrix::granted($model);
            $targets = $granted ? self::withPrerequisites($permission) : self::withDependents($permission);
            $changed = [];
            foreach ($targets as $target) {
                if (in_array($target, $held, true) === $granted || in_array($target, Permissions::LOCKED, true)) {
                    continue;
                }
                $this->write($model, $target, $granted);
                $changed[] = $target;
            }

            return $changed;
        });

        if ($changed !== []) {
            $this->changed($model);
        }

        return $changed;
    }

    /**
     * Enables or disables every right of a screen module for a role (LOCKED
     * rights never move). Enabling keeps the scope of a right already held;
     * a new right gets the default scope of a system role, « Ses DAS » on a
     * custom role. One audit line for the whole switch, none without change.
     *
     * @return list<string> every right actually changed
     */
    public function setModule(RoleModel $model, ScreenModule $module, bool $enabled): array
    {
        if (! self::editable($model)) {
            throw new AccessDeniedHttpException;
        }
        $rights = array_values(array_filter(
            array_merge(...array_values(Permissions::groupsOf($module)) ?: [[]]),
            fn (string $p) => ! in_array($p, Permissions::LOCKED, true),
        ));

        $changed = DB::transaction(function () use ($model, $module, $enabled, $rights): array {
            $held = RoleMatrix::granted($model);
            $changed = array_values($enabled ? array_diff($rights, $held) : array_intersect($rights, $held));
            if ($changed === []) {
                return [];
            }
            $roleId = (string) $model->getKey();
            if ($enabled) {
                $model->givePermissionTo($changed);
                DB::table(Scopes::TABLE)->where('role_id', $roleId)->whereIn('permission', $changed)->delete();
                $system = $model->systemRole();
                if ($system !== null) {
                    PermissionSync::writeDefaultScopes($roleId, $system, $changed, $this->tenants->id());
                } else {
                    $rows = array_map(fn (string $p) => ['tenant_id' => $this->tenants->id(), 'role_id' => $roleId, 'permission' => $p, 'scope' => AccessScope::Das->value],
                        array_values(array_filter($changed, fn (string $p) => Permissions::isScoped($p))));
                    DB::table(Scopes::TABLE)->insertOrIgnore($rows);
                }
            } else {
                $model->revokePermissionTo($changed);
                DB::table(Scopes::TABLE)->where('role_id', $roleId)->whereIn('permission', $changed)->delete();
            }
            $this->audit->record($enabled ? 'roles.module_enabled' : 'roles.module_disabled', $model, [], [
                'role' => $model->name, 'role_label' => $model->label(), 'module' => $module->value, 'permissions' => $changed,
            ]);

            return $changed;
        });

        if ($changed !== []) {
            $this->changed($model);
        }

        return $changed;
    }

    /** One right granted or revoked, journaled (inside the caller's transaction). */
    private function write(RoleModel $model, string $permission, bool $granted): void
    {
        $granted ? $model->givePermissionTo($permission) : $model->revokePermissionTo($permission);
        // Re-granting never widens a role: the default scope comes back (none declared = all).
        DB::table(Scopes::TABLE)->where('role_id', $model->getKey())->where('permission', $permission)->delete();
        $system = $model->systemRole();
        if ($granted && $system !== null) {
            PermissionSync::writeDefaultScopes((string) $model->getKey(), $system, [$permission], $this->tenants->id());
        }
        $this->audit->record($granted ? 'roles.permission_granted' : 'roles.permission_revoked', $model, [], ['role' => $model->name, 'role_label' => $model->label(), 'permission' => $permission]);
        $model->unsetRelation('permissions');
    }

    /** @return list<string> the right then its prerequisites, nearest first */
    private static function withPrerequisites(string $permission): array
    {
        $chain = [$permission];
        while (($next = Permissions::requires(end($chain))) !== null && ! in_array($next, $chain, true)) {
            $chain[] = $next;
        }

        return $chain;
    }

    /** @return list<string> the right then every right depending on it, transitively */
    private static function withDependents(string $permission): array
    {
        $all = [$permission];
        for ($i = 0; $i < count($all); $i++) {
            foreach (Permissions::dependents($all[$i]) as $dependent) {
                if (! in_array($dependent, $all, true)) {
                    $all[] = $dependent;
                }
            }
        }

        return $all;
    }

    /**
     * Changes the scope of a granted, scoped permission (journaled with the
     * previous value).
     */
    public function setScope(RoleModel $model, string $permission, AccessScope $scope): void
    {
        self::guard($model, $permission);
        if (! Permissions::isScoped($permission)) {
            throw new AccessDeniedHttpException;
        }
        if (! Permissions::allowsScope($permission, $scope)) {
            throw new UserFacingHttpException(422, "Ce périmètre n'est pas proposé pour ce droit.");
        }

        DB::transaction(function () use ($model, $permission, $scope): void {
            if (! $model->permissions()->where('name', $permission)->exists()) {
                throw new UserFacingHttpException(422, 'Accordez d\'abord ce droit.');
            }
            $current = DB::table(Scopes::TABLE)->where('role_id', $model->getKey())->where('permission', $permission)->value('scope');
            $before = AccessScope::tryFrom((string) $current) ?? AccessScope::All;
            if ($before === $scope) {
                return;
            }
            DB::table(Scopes::TABLE)->upsert(
                [['tenant_id' => $this->tenants->id(), 'role_id' => $model->getKey(), 'permission' => $permission, 'scope' => $scope->value, 'updated_at' => now()]],
                ['role_id', 'permission'],
                ['scope', 'updated_at'],
            );
            $this->audit->record('roles.scope_changed', $model, ['permission' => $permission, 'scope' => $before->value], ['permission' => $permission, 'scope' => $scope->value, 'role' => $model->name, 'role_label' => $model->label()]);
        });

        $this->changed($model);
    }

    /**
     * Exactly the default permissions of a system role, all recorded as
     * offered; no right at all for a custom role.
     */
    public function reset(RoleModel $model): void
    {
        if (! self::editable($model)) {
            throw new AccessDeniedHttpException;
        }
        $system = $model->systemRole();
        $defaults = self::defaults($model);

        DB::transaction(function () use ($model, $system, $defaults): void {
            $model->syncPermissions($defaults);
            DB::table(Scopes::TABLE)->where('role_id', $model->getKey())->delete();
            if ($system !== null) {
                PermissionSync::writeDefaultScopes((string) $model->getKey(), $system, $defaults, $this->tenants->id());
                DB::table(PermissionSync::TABLE)->insertOrIgnore(array_map(fn (string $permission) => [
                    'tenant_id' => $this->tenants->id(),
                    'role' => $system->value,
                    'permission' => $permission,
                ], $defaults));
            }
            $this->audit->record('roles.reset', $model, [], ['role' => $model->name, 'role_label' => $model->label()]);
        });

        $this->changed($model);
    }

    private static function guard(RoleModel $role, string $permission): void
    {
        if (! self::editable($role) || in_array($permission, Permissions::LOCKED, true)) {
            throw new AccessDeniedHttpException;
        }
    }

    /**
     * Drops the organisme's cached catalogue (key per tenant,
     * TenantPermissionRegistrar) and tells the modules (after commit).
     */
    private function changed(RoleModel $role): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Scopes::forget();
        $role->unsetRelation('permissions');
        DB::afterCommit(fn () => RoleScopesChanged::dispatch($role));
    }
}
