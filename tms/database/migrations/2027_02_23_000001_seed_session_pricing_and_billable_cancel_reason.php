<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Marchés, forfait par session (spec 2026-12-15 § 4.1, § 4.4, § 5 bis 5):
 * the « Session (forfait) » pricing unit (meta.unit = session) and the
 * « Annulée par le commanditaire » cancel reason (meta.billable_cancellation)
 * for the organismes that already exist (new ones get them from the
 * reference seeder). Run per organisme (FORCE RLS). Idempotent: an item is
 * matched on (list, code), soft-deleted ones included; no reason is added
 * when the organisme already ticked one.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->eachTenant(function (string $tenantId): void {
            if (! DB::table('reference_items')->where('list', 'pricing_unit')->where('code', 'session-forfait')->exists()) {
                $this->insert($tenantId, 'pricing_unit', 'session-forfait', 'Session (forfait)', ['unit' => 'session']);
            }

            $ticked = DB::table('reference_items')->where('list', 'cancel_reason')->whereRaw("meta->>'billable_cancellation' = 'true'")->exists();
            $exists = DB::table('reference_items')->where('list', 'cancel_reason')->where('code', 'annulee-par-le-commanditaire')->exists();
            if (! $ticked && ! $exists) {
                $this->insert($tenantId, 'cancel_reason', 'annulee-par-le-commanditaire', 'Annulée par le commanditaire', ['billable_cancellation' => true]);
            }
        });
    }

    public function down(): void
    {
        $this->eachTenant(function (): void {
            DB::table('reference_items')->where('list', 'pricing_unit')->where('code', 'session-forfait')->delete();
            DB::table('reference_items')->where('list', 'cancel_reason')->where('code', 'annulee-par-le-commanditaire')->delete();
        });
    }

    /** @param array<string, mixed> $meta */
    private function insert(string $tenantId, string $list, string $code, string $label, array $meta): void
    {
        DB::table('reference_items')->insert([
            'id' => (string) Str::uuid7(),
            'tenant_id' => $tenantId,
            'list' => $list,
            'code' => $code,
            'label' => $label,
            'position' => (int) DB::table('reference_items')->where('list', $list)->max('position') + 1,
            'is_system' => false,
            'is_active' => true,
            'meta' => json_encode($meta),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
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
