<?php

use App\Modules\Core\References\RegionLists;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Marchés M6b: the closed lists of the Région trainee import for the
 * organismes that already exist (new ones get them from the reference
 * seeder), and the « prescripteur » flag (meta.prescriber) on the delivered
 * organisation type. Run per organisme (FORCE RLS). Idempotent: an item is
 * matched on (list, code), soft-deleted ones included.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->eachTenant(function (string $tenantId): void {
            foreach (RegionLists::items() as $list => $values) {
                $proposed = $this->proposedFrom($list);
                $existing = DB::table('reference_items')->where('list', $list)->pluck('code')->flip();
                foreach ($values as $i => ['key' => $key, 'label' => $label]) {
                    if (isset($existing['r'.$key])) {
                        continue;
                    }
                    DB::table('reference_items')->insert([
                        'id' => (string) Str::uuid7(),
                        'tenant_id' => $tenantId,
                        'list' => $list,
                        'code' => 'r'.$key,
                        'label' => $label,
                        'position' => $i + 1,
                        'is_system' => false,
                        'is_active' => true,
                        'meta' => json_encode(['region_key' => $key, ...(isset($proposed[$key]) ? ['proposed_from' => $proposed[$key]] : [])]),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            }

            $type = DB::table('reference_items')->where('list', 'organisation_type')->where('code', 'prescripteur')->first();
            if ($type !== null) {
                $meta = json_decode((string) ($type->meta ?? 'null'), true) ?? [];
                DB::table('reference_items')->where('id', $type->id)->update(['meta' => json_encode([...$meta, 'prescriber' => true])]);
            }
        });
    }

    public function down(): void
    {
        $this->eachTenant(function (): void {
            DB::table('reference_items')->where('list', 'like', 'region\_%')->delete();
            foreach (DB::table('reference_items')->where('list', 'organisation_type')->whereNotNull('meta')->get() as $type) {
                $meta = json_decode((string) $type->meta, true) ?? [];
                if (array_key_exists('prescriber', $meta)) {
                    unset($meta['prescriber']);
                    DB::table('reference_items')->where('id', $type->id)->update(['meta' => $meta === [] ? null : json_encode($meta)]);
                }
            }
        });
    }

    /** @return array<string, list<string>> */
    private function proposedFrom(string $list): array
    {
        if (! isset(RegionLists::PROPOSED_FROM[$list])) {
            return [];
        }
        [$source, $codes] = RegionLists::PROPOSED_FROM[$list];
        $ids = DB::table('reference_items')->where('list', $source)->whereIn('code', array_keys($codes))->pluck('id', 'code');
        $proposed = [];
        foreach ($codes as $code => $key) {
            if (isset($ids[$code])) {
                $proposed[$key][] = (string) $ids[$code];
            }
        }

        return $proposed;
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
