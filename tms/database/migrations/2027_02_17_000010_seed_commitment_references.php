<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Marchés publics (M1): default commitment types, billing modes (meta.billing)
 * and pricing units (meta.unit) for the organismes that already exist (new
 * ones get them from the reference seeder). Run per organisme (FORCE RLS).
 * Idempotent: an item is matched on (list, code), soft-deleted ones included;
 * nothing existing is touched. Literal values, never the seeder's constants.
 */
return new class extends Migration
{
    /** @var array<string, list<array{0: string, 1: array<string, string>|null}>> */
    private const VALUES = [
        'commitment_type' => [['Marché', null], ['Accord-cadre', null], ['Convention / subvention', null], ['Aide individuelle', null]],
        'commitment_billing_mode' => [['Par dossier', ['billing' => 'dossier']], ['Global par lot', ['billing' => 'lot_hours']], ['Forfait par place', ['billing' => 'per_place']], ['Avance – acomptes – solde', ['billing' => 'schedule']]],
        'pricing_unit' => [['Heure stagiaire', ['unit' => 'hour']], ['Place', ['unit' => 'place']], ['Forfait', ['unit' => 'flat']]],
    ];

    public function up(): void
    {
        $this->eachTenant(function (string $tenantId): void {
            foreach (self::VALUES as $list => $items) {
                foreach ($items as $i => [$label, $meta]) {
                    $code = Str::slug($label);
                    if (DB::table('reference_items')->where('list', $list)->where('code', $code)->exists()) {
                        continue;
                    }
                    DB::table('reference_items')->insert([
                        'id' => (string) Str::uuid7(),
                        'tenant_id' => $tenantId,
                        'list' => $list,
                        'code' => $code,
                        'label' => $label,
                        'position' => $i + 1,
                        'is_system' => false,
                        'is_active' => true,
                        'meta' => $meta === null ? null : json_encode($meta),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            }
        });
    }

    public function down(): void
    {
        $this->eachTenant(function (): void {
            DB::table('reference_items')->whereIn('list', array_keys(self::VALUES))->delete();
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
