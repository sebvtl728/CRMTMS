<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * CRM › Partenaires (spec 2026-12-23 § 5.1): the « Revendeur » organisation
 * type, the partner kind (meta.partner) of « Sous-traitant » and
 * « Revendeur », and the units of a partner price (partner_unit). Run per
 * organisme (FORCE RLS) on literal codes; nothing an organisme already set
 * is changed.
 */
return new class extends Migration
{
    /** @var array<string, string> code => kind */
    private const KINDS = ['sous-traitant' => 'subcontractor', 'revendeur' => 'reseller'];

    private const UNITS = ['Jour', 'Stagiaire', 'Forfait'];

    public function up(): void
    {
        $this->eachTenant(function (string $tenantId): void {
            $types = DB::table('reference_items')->where('list', 'organisation_type');
            if (! (clone $types)->where('code', 'revendeur')->exists()) {
                DB::table('reference_items')->insert([
                    'id' => (string) Str::uuid7(), 'tenant_id' => $tenantId, 'list' => 'organisation_type', 'code' => 'revendeur',
                    'label' => 'Revendeur', 'position' => (int) (clone $types)->max('position') + 1, 'is_system' => false, 'is_active' => true,
                    'meta' => null, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
            foreach (self::KINDS as $code => $kind) {
                DB::table('reference_items')->where('list', 'organisation_type')->where('code', $code)
                    ->whereRaw("coalesce(meta->>'partner', '') = ''")
                    ->update(['meta' => DB::raw("coalesce(meta, '{}'::jsonb) || jsonb_build_object('partner', '".$kind."')")]);
            }
            if (! DB::table('reference_items')->where('list', 'partner_unit')->exists()) {
                foreach (self::UNITS as $i => $label) {
                    DB::table('reference_items')->insert([
                        'id' => (string) Str::uuid7(), 'tenant_id' => $tenantId, 'list' => 'partner_unit', 'code' => Str::slug($label),
                        'label' => $label, 'position' => $i + 1, 'is_system' => false, 'is_active' => true,
                        'meta' => null, 'created_at' => now(), 'updated_at' => now(),
                    ]);
                }
            }
        });
    }

    public function down(): void
    {
        $this->eachTenant(function (): void {
            DB::table('reference_items')->where('list', 'organisation_type')->whereRaw("meta ? 'partner'")
                ->update(['meta' => DB::raw("meta - 'partner'")]);
        });
    }

    private function eachTenant(callable $fn): void
    {
        $previous = DB::selectOne("select current_setting('app.tenant_id', true) as v")->v ?? '';
        foreach (DB::table('tenants')->pluck('id') as $tenantId) {
            DB::statement("select set_config('app.tenant_id', ?, true)", [$tenantId]);
            $fn((string) $tenantId);
        }
        DB::statement("select set_config('app.tenant_id', ?, true)", [$previous]);
    }
};
