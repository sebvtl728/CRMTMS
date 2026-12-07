<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\PermissionRegistrar;

/**
 * 0.15.59: « Administration › Sauvegardes » gets its own right,
 * backups.manage, instead of settings.manage. Nobody loses access: every
 * role and every user holding settings.manage directly also gets
 * backups.manage. The right is recorded as offered for every role, so
 * tms:permissions:sync grants nothing more (an administrator may then remove
 * it from a role on the « Rôles et droits » screen).
 *
 * Literal names, never the constants. Run per tenant (FORCE RLS); the
 * permissions catalogue is global.
 */
return new class extends Migration
{
    private const GUARD = 'web';

    private const FROM = 'settings.manage';

    private const NEW = 'backups.manage';

    public function up(): void
    {
        if (! DB::table('permissions')->where('name', self::NEW)->where('guard_name', self::GUARD)->exists()) {
            DB::table('permissions')->insert(['id' => (string) Str::uuid7(), 'name' => self::NEW, 'guard_name' => self::GUARD, 'created_at' => now(), 'updated_at' => now()]);
        }
        $newId = DB::table('permissions')->where('name', self::NEW)->where('guard_name', self::GUARD)->value('id');
        $fromId = DB::table('permissions')->where('name', self::FROM)->where('guard_name', self::GUARD)->value('id');

        $this->eachTenant(function (string $tenantId) use ($newId, $fromId): void {
            if ($fromId !== null) {
                DB::table('role_has_permissions')->insertOrIgnore(DB::table('role_has_permissions')->where('permission_id', $fromId)->pluck('role_id')
                    ->map(fn (string $roleId) => ['permission_id' => $newId, 'role_id' => $roleId, 'tenant_id' => $tenantId])->all());
                DB::table('model_has_permissions')->insertOrIgnore(DB::table('model_has_permissions')->where('permission_id', $fromId)->get(['model_type', 'model_id'])
                    ->map(fn (object $row) => ['permission_id' => $newId, 'model_type' => $row->model_type, 'model_id' => $row->model_id, 'tenant_id' => $tenantId])->all());
            }
            DB::table('role_permission_defaults_applied')->insertOrIgnore(DB::table('roles')->pluck('name')
                ->map(fn (string $role) => ['tenant_id' => $tenantId, 'role' => $role, 'permission' => self::NEW])->all());
            $this->forgetTenantCache($tenantId);
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        $newId = DB::table('permissions')->where('name', self::NEW)->where('guard_name', self::GUARD)->value('id');

        $this->eachTenant(function (string $tenantId) use ($newId): void {
            if ($newId !== null) {
                DB::table('role_has_permissions')->where('permission_id', $newId)->delete();
                DB::table('model_has_permissions')->where('permission_id', $newId)->delete();
            }
            DB::table('role_permission_defaults_applied')->where('permission', self::NEW)->delete();
            $this->forgetTenantCache($tenantId);
        });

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

    /** The spatie cache is per tenant (TenantPermissionRegistrar). */
    private function forgetTenantCache(string $tenantId): void
    {
        app(PermissionRegistrar::class)->getCacheStore()->forget(config('permission.cache.key').'.'.$tenantId);
    }
};
