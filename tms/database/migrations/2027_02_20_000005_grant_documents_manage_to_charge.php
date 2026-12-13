<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/**
 * 2026-12-13 (UX audit): the « Chargé de relations » issues the documents
 * of the dossiers it sees. In each organisme, documents.manage goes to the
 * charge_relations role when it holds documents.view, with the same scope
 * (no row = « Tout l'organisme »). A role whose administrator removed the
 * view right is left as it is. The right counts as offered to the role:
 * tms:permissions:sync, run right after (ops/migrate.sh), changes nothing.
 *
 * Literal names, never the module constants. Run per tenant (FORCE RLS).
 * Idempotent.
 */
return new class extends Migration
{
    private const GUARD = 'web';

    private const ROLE = 'charge_relations';

    private const VIEW = 'documents.view';

    private const MANAGE = 'documents.manage';

    public function up(): void
    {
        $view = DB::table('permissions')->where('name', self::VIEW)->where('guard_name', self::GUARD)->value('id');
        $manage = DB::table('permissions')->where('name', self::MANAGE)->where('guard_name', self::GUARD)->value('id');
        if ($view === null || $manage === null) {
            return;
        }

        $this->eachTenant(function (string $tenantId) use ($view, $manage): void {
            $role = DB::table('roles')->where('name', self::ROLE)->where('guard_name', self::GUARD)->value('id');
            if ($role === null) {
                return;
            }

            DB::table('role_permission_defaults_applied')->insertOrIgnore(['tenant_id' => $tenantId, 'role' => self::ROLE, 'permission' => self::MANAGE]);

            $seesDocuments = DB::table('role_has_permissions')->where('role_id', $role)->where('permission_id', $view)->exists();
            $holds = DB::table('role_has_permissions')->where('role_id', $role)->where('permission_id', $manage)->exists();
            if ($seesDocuments && ! $holds) {
                DB::table('role_has_permissions')->insert(['permission_id' => $manage, 'role_id' => $role, 'tenant_id' => $tenantId]);
                DB::table('role_permission_scopes')->where('role_id', $role)->where('permission', self::MANAGE)->delete();
                $scope = DB::table('role_permission_scopes')->where('role_id', $role)->where('permission', self::VIEW)->value('scope');
                if ($scope !== null) {
                    DB::table('role_permission_scopes')->insert(['tenant_id' => $tenantId, 'role_id' => $role, 'permission' => self::MANAGE, 'scope' => $scope]);
                }
            }

            $this->forgetTenantCache($tenantId);
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /** The right granted is not taken back: an administrator may have kept it on purpose. */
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
