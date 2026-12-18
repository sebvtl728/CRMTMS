<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\PermissionRegistrar;

/**
 * « Rôles et droits » by module: the broad rights are split. Nobody gains
 * nor loses access: every role and every user holding a former right gets
 * the rights that come out of it (with the same scope when the new right is
 * scoped), then settings.manage is retired. The new rights are recorded as
 * offered for every role, so tms:permissions:sync grants nothing more.
 *
 * Literal names, never the constants. Run per tenant (FORCE RLS); the
 * permissions catalogue is global.
 */
return new class extends Migration
{
    private const GUARD = 'web';

    private const RETIRED = 'settings.manage';

    /** New right => [former right, scope copied]. */
    private const SPLITS = [
        'admissions.info_meetings.view' => ['admissions.candidatures.view', true],
        'admissions.info_meetings.manage' => ['admissions.candidatures.update', true],
        'admissions.info_meetings.validate' => ['admissions.candidatures.update', true],
        'admissions.positioning.manage' => ['admissions.candidatures.update', true],
        'admissions.id_scan' => ['admissions.candidatures.update', false],
        'admissions.rqth.view' => ['admissions.sensitive.view', false],
        'admissions.adaptation.view' => ['admissions.sensitive.view', false],
        'admissions.interview_report.view' => ['admissions.sensitive.view', false],
        'settings.security' => ['settings.manage', false],
        'settings.mail_templates' => ['settings.manage', false],
        'settings.document_texts' => ['settings.manage', false],
        'settings.automation' => ['settings.manage', false],
        'settings.custom_fields' => ['settings.manage', false],
        'settings.gdpr' => ['settings.manage', false],
        'settings.sandbox' => ['settings.manage', false],
        'crm.settings' => ['settings.manage', false],
        'sessions.settings' => ['settings.manage', false],
        'admissions.settings' => ['settings.manage', false],
        'finance.settings' => ['settings.manage', false],
        'marches.settings' => ['settings.manage', false],
    ];

    public function up(): void
    {
        foreach (array_keys(self::SPLITS) as $name) {
            $this->ensure($name);
        }
        $retiredId = $this->id(self::RETIRED);

        $this->eachTenant(function (string $tenantId) use ($retiredId): void {
            foreach (self::SPLITS as $new => [$old, $scoped]) {
                $this->copy($old, $new, $scoped, $tenantId);
                DB::table('role_permission_defaults_applied')->insertOrIgnore(DB::table('roles')->pluck('name')
                    ->map(fn (string $role) => ['tenant_id' => $tenantId, 'role' => $role, 'permission' => $new])->all());
            }
            if ($retiredId !== null) {
                DB::table('role_has_permissions')->where('permission_id', $retiredId)->delete();
                DB::table('model_has_permissions')->where('permission_id', $retiredId)->delete();
            }
            DB::table('role_permission_scopes')->where('permission', self::RETIRED)->delete();
            DB::table('role_permission_defaults_applied')->where('permission', self::RETIRED)->delete();
            $this->forgetTenantCache($tenantId);
        });

        if ($retiredId !== null) {
            DB::table('permissions')->where('id', $retiredId)->delete();
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        $retiredId = $this->ensure(self::RETIRED);
        $securityId = $this->id('settings.security');
        $newIds = DB::table('permissions')->whereIn('name', array_keys(self::SPLITS))->where('guard_name', self::GUARD)->pluck('id')->all();

        $this->eachTenant(function (string $tenantId) use ($retiredId, $securityId, $newIds): void {
            if ($securityId !== null) {
                DB::table('role_has_permissions')->insertOrIgnore(DB::table('role_has_permissions')->where('permission_id', $securityId)->pluck('role_id')
                    ->map(fn (string $roleId) => ['permission_id' => $retiredId, 'role_id' => $roleId, 'tenant_id' => $tenantId])->all());
                DB::table('model_has_permissions')->insertOrIgnore(DB::table('model_has_permissions')->where('permission_id', $securityId)->get(['model_type', 'model_id'])
                    ->map(fn (object $row) => ['permission_id' => $retiredId, 'model_type' => $row->model_type, 'model_id' => $row->model_id, 'tenant_id' => $tenantId])->all());
            }
            DB::table('role_has_permissions')->whereIn('permission_id', $newIds)->delete();
            DB::table('model_has_permissions')->whereIn('permission_id', $newIds)->delete();
            DB::table('role_permission_scopes')->whereIn('permission', array_keys(self::SPLITS))->delete();
            DB::table('role_permission_defaults_applied')->whereIn('permission', array_keys(self::SPLITS))->delete();
            $this->forgetTenantCache($tenantId);
        });

        DB::table('permissions')->whereIn('id', $newIds)->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /** Every role and user holding $old gets $new; with $scoped, the role's scope of $old too. */
    private function copy(string $old, string $new, bool $scoped, string $tenantId): void
    {
        $oldId = $this->id($old);
        if ($oldId === null) {
            return;
        }
        $newId = $this->id($new);
        $roles = DB::table('role_has_permissions')->where('permission_id', $oldId)->pluck('role_id');
        DB::table('role_has_permissions')->insertOrIgnore($roles
            ->map(fn (string $roleId) => ['permission_id' => $newId, 'role_id' => $roleId, 'tenant_id' => $tenantId])->all());
        DB::table('model_has_permissions')->insertOrIgnore(DB::table('model_has_permissions')->where('permission_id', $oldId)->get(['model_type', 'model_id'])
            ->map(fn (object $row) => ['permission_id' => $newId, 'model_type' => $row->model_type, 'model_id' => $row->model_id, 'tenant_id' => $tenantId])->all());
        if ($scoped) {
            DB::table('role_permission_scopes')->insertOrIgnore(DB::table('role_permission_scopes')->where('permission', $old)->whereIn('role_id', $roles)->get(['role_id', 'scope'])
                ->map(fn (object $row) => ['tenant_id' => $tenantId, 'role_id' => $row->role_id, 'permission' => $new, 'scope' => $row->scope])->all());
        }
    }

    private function ensure(string $name): string
    {
        if ($this->id($name) === null) {
            DB::table('permissions')->insert(['id' => (string) Str::uuid7(), 'name' => $name, 'guard_name' => self::GUARD, 'created_at' => now(), 'updated_at' => now()]);
        }

        return (string) $this->id($name);
    }

    private function id(string $name): ?string
    {
        $id = DB::table('permissions')->where('name', $name)->where('guard_name', self::GUARD)->value('id');

        return $id === null ? null : (string) $id;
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
