<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Marchés publics (M3, appels d'offres): default tender stages, roles in a
 * groupement, lot results, response documents and the three tender loss
 * reasons for the organismes that already exist (new ones get them from the
 * reference seeder). Run per organisme (FORCE RLS). Idempotent: an item is
 * matched on (list, code), soft-deleted ones included; nothing existing is
 * touched; an appended loss reason goes after the organisme's last one.
 * Literal values, never the seeder's constants.
 */
return new class extends Migration
{
    /** @var array<string, list<array{0: string, 1: array<string, mixed>|null, 2?: bool}>> label, meta, system */
    private const VALUES = [
        'tender_stage' => [
            ['Veille', ['probability' => 10, 'outcome' => null]],
            ['Go/No-go', ['probability' => 20, 'outcome' => null]],
            ['En rédaction', ['probability' => 40, 'outcome' => null]],
            ['Déposé', ['probability' => 60, 'outcome' => null]],
            ['Gagné', ['probability' => 100, 'outcome' => 'won'], true],
            ['Perdu', ['probability' => 0, 'outcome' => 'lost'], true],
            ['Infructueux', ['probability' => 0, 'outcome' => 'lost', 'tender' => 'unsuccessful'], true],
        ],
        'tender_role' => [['Seul', ['role' => 'solo']], ['Mandataire', ['role' => 'lead']], ['Co-traitant', ['role' => 'member']], ['Sous-traitant', ['role' => 'subcontractor']]],
        'tender_lot_result' => [['En attente', null], ['Gagné', ['outcome' => 'won']], ['Perdu', ['outcome' => 'lost']], ['Infructueux', ['outcome' => 'unsuccessful']]],
        'tender_document_type' => [['DC1', null], ['DC2', null], ['Mémoire technique', null], ['BPU / DPGF', null], ['Attestations fiscales et sociales', null], ['Kbis', null], ['Références', null]],
        'loss_reason' => [['Non répondu', ['tender' => 'no_go']], ['Lots non retenus', ['tender' => 'lots_lost']], ['Infructueux', ['tender' => 'unsuccessful']]],
    ];

    public function up(): void
    {
        $this->eachTenant(function (string $tenantId): void {
            foreach (self::VALUES as $list => $items) {
                $position = (int) DB::table('reference_items')->where('list', $list)->max('position');
                foreach ($items as $item) {
                    [$label, $meta] = $item;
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
                        'position' => ++$position,
                        'is_system' => $item[2] ?? false,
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
            DB::table('reference_items')->whereIn('list', ['tender_stage', 'tender_role', 'tender_lot_result', 'tender_document_type'])->delete();
            DB::table('reference_items')->where('list', 'loss_reason')->whereIn('code', ['non-repondu', 'lots-non-retenus', 'infructueux'])->delete();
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
