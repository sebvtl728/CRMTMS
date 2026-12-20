<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * The family of a module of a training (reference list module_family), which
 * groups the modules in the apprenticeship booklet, and its default values
 * for the organismes that already exist (new ones get them from the reference
 * seeder). Seeding run per organisme (FORCE RLS), idempotent on (list, code).
 */
return new class extends Migration
{
    private const VALUES = ['Bloc disciplinaire', 'Bloc transversal', 'Remise à niveau'];

    public function up(): void
    {
        Schema::table('training_modules', function (Blueprint $table) {
            $table->foreignUuid('family_id')->nullable()->constrained('reference_items');
            $table->index('family_id');
        });
        $this->eachTenant(function (string $tenantId): void {
            foreach (self::VALUES as $i => $label) {
                $code = Str::slug($label);
                if (DB::table('reference_items')->where('list', 'module_family')->where('code', $code)->exists()) {
                    continue;
                }
                DB::table('reference_items')->insert([
                    'id' => (string) Str::uuid7(), 'tenant_id' => $tenantId, 'list' => 'module_family', 'code' => $code, 'label' => $label,
                    'position' => $i + 1, 'is_system' => false, 'is_active' => true, 'meta' => null, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('training_modules', fn (Blueprint $table) => $table->dropConstrainedForeignId('family_id'));
        $this->eachTenant(fn () => DB::table('reference_items')->where('list', 'module_family')->delete());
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
