<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\PermissionRegistrar;

/**
 * Follow-up booklets (spec 2026-11-30, § 9 and § 11 bis 6): the new right
 * sessions.booklets.manage goes to every role (and user, directly) holding
 * admissions.booklet.manage, with the same scope. The old right stays (the
 * apprenticeship booklet still uses it until step 3).
 *
 * The new name is recorded as offered (role_permission_defaults_applied) for
 * every role: tms:permissions:sync, run right after (ops/migrate.sh), grants
 * it to nobody else, and a role whose administrator had removed the old
 * right does not get the new one.
 *
 * Literal names, never the module constants. Run per tenant (FORCE RLS);
 * the permissions catalogue is global.
 */
return new class extends Migration
{
    private const GUARD = 'web';

    private const OLD = 'admissions.booklet.manage';

    private const NEW = 'sessions.booklets.manage';

    public function up(): void
    {
        $old = DB::table('permissions')->where('name', self::OLD)->where('guard_name', self::GUARD)->value('id');
        $new = DB::table('permissions')->where('name', self::NEW)->where('guard_name', self::GUARD)->value('id');
        if ($new === null) {
            $new = (string) Str::uuid7();
            DB::table('permissions')->insert(['id' => $new, 'name' => self::NEW, 'guard_name' => self::GUARD, 'created_at' => now(), 'updated_at' => now()]);
        }

        $this->eachTenant(function (string $tenantId) use ($old, $new): void {
            if ($old !== null) {
                DB::table('role_has_permissions')->insertOrIgnore(DB::table('role_has_permissions')->where('permission_id', $old)->get(['role_id'])
                    ->map(fn (object $row) => ['permission_id' => $new, 'role_id' => $row->role_id, 'tenant_id' => $tenantId])->all());
                DB::table('model_has_permissions')->insertOrIgnore(DB::table('model_has_permissions')->where('permission_id', $old)->get(['model_type', 'model_id'])
                    ->map(fn (object $row) => ['permission_id' => $new, 'model_type' => $row->model_type, 'model_id' => $row->model_id, 'tenant_id' => $tenantId])->all());
            }
            DB::table('role_permission_scopes')->insertOrIgnore(DB::table('role_permission_scopes')->where('permission', self::OLD)->get(['role_id', 'scope'])
                ->map(fn (object $row) => ['tenant_id' => $tenantId, 'role_id' => $row->role_id, 'permission' => self::NEW, 'scope' => $row->scope])->all());
            DB::table('role_permission_defaults_applied')->insertOrIgnore(DB::table('roles')->pluck('name')
                ->map(fn (string $role) => ['tenant_id' => $tenantId, 'role' => $role, 'permission' => self::NEW])->all());
            $this->forgetTenantCache($tenantId);
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        $new = DB::table('permissions')->where('name', self::NEW)->value('id');

        $this->eachTenant(function (string $tenantId) use ($new): void {
            DB::table('role_permission_scopes')->where('permission', self::NEW)->delete();
            DB::table('role_permission_defaults_applied')->where('permission', self::NEW)->delete();
            DB::table('role_has_permissions')->where('permission_id', $new)->delete();
            DB::table('model_has_permissions')->where('permission_id', $new)->delete();
            $this->forgetTenantCache($tenantId);
        });

        DB::table('permissions')->where('name', self::NEW)->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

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
