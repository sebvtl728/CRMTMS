<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/**
 * 2026-12-01: the « Commercial » system role becomes « Admin (bureau) »
 * (roles.name stays « commercial ») with, for now, the direction's rights.
 * In each organisme, the role is completed, never reduced (the user's
 * choice): an administrator's customisation of it is kept.
 *
 *  - every right the organisme's direction role holds is granted, except the
 *    locked ones (users, roles, connectors: administrator only);
 *  - a right granted here takes the direction's scope; a right both hold is
 *    widened to the direction's scope when that one is wider (no row =
 *    « Tout l'organisme »), never narrowed;
 *  - every right offered to the direction counts as offered to the role:
 *    tms:permissions:sync, run right after (ops/migrate.sh), does not give
 *    it a right the direction's administrator removed.
 *
 * Literal names, never the module constants. Run per tenant (FORCE RLS).
 * Idempotent. The 2FA setting of the role is left as it is.
 */
return new class extends Migration
{
    private const GUARD = 'web';

    private const ROLE = 'commercial';

    private const SOURCE = 'direction';

    private const LOCKED = ['users.manage', 'roles.manage', 'connectors.manage'];

    private const RANK = ['trainer' => 0, 'own' => 1, 'das' => 2, 'all' => 3];

    public function up(): void
    {
        $this->eachTenant(function (string $tenantId): void {
            $role = DB::table('roles')->where('name', self::ROLE)->where('guard_name', self::GUARD)->value('id');
            $source = DB::table('roles')->where('name', self::SOURCE)->where('guard_name', self::GUARD)->value('id');
            if ($role === null || $source === null) {
                return;
            }

            $locked = DB::table('permissions')->whereIn('name', self::LOCKED)->pluck('id')->all();
            $sourceRights = DB::table('role_has_permissions')->where('role_id', $source)->whereNotIn('permission_id', $locked)->pluck('permission_id')->all();
            $held = DB::table('role_has_permissions')->where('role_id', $role)->pluck('permission_id')->all();
            $names = DB::table('permissions')->whereIn('id', $sourceRights)->pluck('name', 'id')->all();
            $sourceScopes = DB::table('role_permission_scopes')->where('role_id', $source)->pluck('scope', 'permission')->all();
            $roleScopes = DB::table('role_permission_scopes')->where('role_id', $role)->pluck('scope', 'permission')->all();

            foreach ($sourceRights as $permissionId) {
                $name = $names[$permissionId];
                $wanted = $sourceScopes[$name] ?? 'all';
                $granted = ! in_array($permissionId, $held, true);
                $current = $roleScopes[$name] ?? 'all';

                if ($granted) {
                    DB::table('role_has_permissions')->insertOrIgnore(['permission_id' => $permissionId, 'role_id' => $role, 'tenant_id' => $tenantId]);
                } elseif (self::RANK[$wanted] <= self::RANK[$current]) {
                    continue;
                }

                DB::table('role_permission_scopes')->where('role_id', $role)->where('permission', $name)->delete();
                if ($wanted !== 'all') {
                    DB::table('role_permission_scopes')->insert(['tenant_id' => $tenantId, 'role_id' => $role, 'permission' => $name, 'scope' => $wanted]);
                }
            }

            DB::table('role_permission_defaults_applied')->insertOrIgnore(DB::table('role_permission_defaults_applied')->where('role', self::SOURCE)->pluck('permission')
                ->map(fn (string $permission) => ['tenant_id' => $tenantId, 'role' => self::ROLE, 'permission' => $permission])->all());

            $this->forgetTenantCache($tenantId);
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /** Rights granted are not taken back (the role was completed, not replaced). */
    public function down(): void {}

    /**
     * Runs $fn in each tenant's RLS context (transaction-local setting).
     *
     * @param  callable(string): void  $fn
     */
    private function eachTenant(callable $fn): void
    {
        $previous = DB::selectOne("select current_setting('app.tenant_id', true) as v")->v ?? '';

        foreach (DB::table('tenants')->pluck('id') as $tenantId) {
            DB::statement("select set_config('app.tenant_id', ?, true)", [$tenantId]);
            $fn((string) $tenantId);
        }

        DB::statement("select set_config('app.tenant_id', ?, true)", [$previous]);
    }

    /**
     * The spatie cache is per tenant (TenantPermissionRegistrar).
     */
    private function forgetTenantCache(string $tenantId): void
    {
        app(PermissionRegistrar::class)->getCacheStore()->forget(config('permission.cache.key').'.'.$tenantId);
    }
};
