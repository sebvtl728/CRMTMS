<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\PermissionRegistrar;

/**
 * Follow-up booklets, step 3 (spec 2026-11-30, § 9): the apprenticeship
 * booklet now lives on the follow-up booklet, reached by
 * sessions.booklets.manage. Every role (and user, directly) still holding
 * admissions.booklet.manage without the new right receives it, with the
 * scope of the former one (a custom role created after step 1); a holder of
 * both keeps its own scope of the new right. Then the former right is
 * retired everywhere: role_has_permissions, model_has_permissions,
 * role_permission_scopes, role_permission_defaults_applied, and its row of
 * the permissions catalogue (the module no longer declares it: the sync
 * never creates it again).
 *
 * Literal names, never the module constants. Run per tenant (FORCE RLS);
 * the permissions catalogue is global. Idempotent.
 */
return new class extends Migration
{
    private const GUARD = 'web';

    private const OLD = 'admissions.booklet.manage';

    private const NEW = 'sessions.booklets.manage';

    public function up(): void
    {
        $old = DB::table('permissions')->where('name', self::OLD)->where('guard_name', self::GUARD)->value('id');
        if ($old === null) {
            return;
        }
        $new = DB::table('permissions')->where('name', self::NEW)->where('guard_name', self::GUARD)->value('id');
        if ($new === null) {
            $new = (string) Str::uuid7();
            DB::table('permissions')->insert(['id' => $new, 'name' => self::NEW, 'guard_name' => self::GUARD, 'created_at' => now(), 'updated_at' => now()]);
        }

        $this->eachTenant(function (string $tenantId) use ($old, $new): void {
            // Roles holding the former right only: the new one, with the former scope (none = « Tout »).
            $withNew = DB::table('role_has_permissions')->where('permission_id', $new)->pluck('role_id')->all();
            $roles = DB::table('role_has_permissions')->where('permission_id', $old)->whereNotIn('role_id', $withNew)->pluck('role_id')->all();
            DB::table('role_has_permissions')->insertOrIgnore(array_map(fn ($roleId) => ['permission_id' => $new, 'role_id' => $roleId, 'tenant_id' => $tenantId], $roles));
            DB::table('role_permission_scopes')->where('permission', self::NEW)->whereIn('role_id', $roles)->delete();
            DB::table('role_permission_scopes')->insertOrIgnore(DB::table('role_permission_scopes')->where('permission', self::OLD)->whereIn('role_id', $roles)->get(['role_id', 'scope'])
                ->map(fn (object $row) => ['tenant_id' => $tenantId, 'role_id' => $row->role_id, 'permission' => self::NEW, 'scope' => $row->scope])->all());
            // Users holding it directly (a direct right is « Tout »).
            DB::table('model_has_permissions')->insertOrIgnore(DB::table('model_has_permissions')->where('permission_id', $old)->get(['model_type', 'model_id'])
                ->map(fn (object $row) => ['permission_id' => $new, 'model_type' => $row->model_type, 'model_id' => $row->model_id, 'tenant_id' => $tenantId])->all());
            // The new right counts as offered to every role: the sync grants it to nobody else.
            DB::table('role_permission_defaults_applied')->insertOrIgnore(DB::table('roles')->pluck('name')
                ->map(fn (string $role) => ['tenant_id' => $tenantId, 'role' => $role, 'permission' => self::NEW])->all());

            DB::table('role_has_permissions')->where('permission_id', $old)->delete();
            DB::table('model_has_permissions')->where('permission_id', $old)->delete();
            DB::table('role_permission_scopes')->where('permission', self::OLD)->delete();
            DB::table('role_permission_defaults_applied')->where('permission', self::OLD)->delete();
            $this->forgetTenantCache($tenantId);
        });

        DB::table('permissions')->where('id', $old)->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /** The former right is not given back (sessions.booklets.manage replaces it). */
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
