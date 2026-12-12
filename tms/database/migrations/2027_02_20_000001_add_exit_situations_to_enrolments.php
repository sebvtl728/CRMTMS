<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Marchés M5: the situation of a trainee at his exit and six months later
 * (reference list exit_situation, meta.family), and its default values for
 * the organismes that already exist (new ones get them from the reference
 * seeder). Seeding run per organisme (FORCE RLS), idempotent on (list, code);
 * literal values, never the seeder's constants.
 */
return new class extends Migration
{
    /** @var list<array{0: string, 1: string}> */
    private const VALUES = [['Emploi', 'employment'], ['Formation', 'training'], ['Recherche d\'emploi', 'seeking'], ['Autre', 'other']];

    public function up(): void
    {
        Schema::table('enrolments', function (Blueprint $table) {
            $table->foreignUuid('exit_situation_id')->nullable()->constrained('reference_items');
            $table->foreignUuid('followup_situation_id')->nullable()->constrained('reference_items');
            $table->date('followup_on')->nullable();
            $table->index('exit_situation_id');
            $table->index('followup_situation_id');
        });
        DB::statement('alter table enrolments add constraint enrolments_followup_check check (followup_situation_id is null or followup_on is not null)');

        $this->eachTenant(function (string $tenantId): void {
            foreach (self::VALUES as $i => [$label, $family]) {
                $code = Str::slug($label);
                if (DB::table('reference_items')->where('list', 'exit_situation')->where('code', $code)->exists()) {
                    continue;
                }
                DB::table('reference_items')->insert([
                    'id' => (string) Str::uuid7(),
                    'tenant_id' => $tenantId,
                    'list' => 'exit_situation',
                    'code' => $code,
                    'label' => $label,
                    'position' => $i + 1,
                    'is_system' => false,
                    'is_active' => true,
                    'meta' => json_encode(['family' => $family]),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('enrolments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('exit_situation_id');
            $table->dropConstrainedForeignId('followup_situation_id');
            $table->dropColumn('followup_on');
        });
        $this->eachTenant(function (): void {
            DB::table('reference_items')->where('list', 'exit_situation')->delete();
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
