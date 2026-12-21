<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * « Annulé », an outcome of a quote that is neither accepted nor refused:
 * status cancelled, day, reason (reference list quote_cancel_reason) and
 * comment. The quotes already refused (not replaced by a new version) get
 * cancellable_refusal: they may be requalified as cancelled once, the
 * cancellation did not exist when they were refused. Default reasons for the
 * organismes that already exist (new ones get them from the reference
 * seeder). Data written per organisme (FORCE RLS), seeding idempotent on
 * (list, code).
 */
return new class extends Migration
{
    private const VALUES = ['Erreur de saisie', 'Doublon', 'Projet reporté', 'Formation annulée', 'Remplacé par un autre devis', 'Autre'];

    public function up(): void
    {
        Schema::table('quotes', function (Blueprint $table) {
            $table->date('cancelled_on')->nullable();
            $table->foreignUuid('cancel_reason_id')->nullable()->constrained('reference_items');
            $table->text('cancel_comment')->nullable();
            $table->boolean('cancellable_refusal')->default(false);
            $table->index('cancel_reason_id');
        });
        DB::statement('alter table quotes drop constraint quotes_status_check');
        DB::statement("alter table quotes add constraint quotes_status_check check (status in ('draft', 'sent', 'reminded', 'accepted', 'refused', 'expired', 'cancelled'))");
        DB::statement("alter table quotes add constraint quotes_cancelled_check check (status <> 'cancelled' or (cancelled_on is not null and cancel_reason_id is not null))");

        $this->eachTenant(function (string $tenantId): void {
            DB::table('quotes')->where('status', 'refused')->whereNull('replaced_by_id')->update(['cancellable_refusal' => true]);
            foreach (self::VALUES as $i => $label) {
                $code = Str::slug($label);
                if (DB::table('reference_items')->where('list', 'quote_cancel_reason')->where('code', $code)->exists()) {
                    continue;
                }
                DB::table('reference_items')->insert([
                    'id' => (string) Str::uuid7(), 'tenant_id' => $tenantId, 'list' => 'quote_cancel_reason', 'code' => $code, 'label' => $label,
                    'position' => $i + 1, 'is_system' => false, 'is_active' => true, 'meta' => null, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        });
    }

    /** A cancelled quote goes back to refused, the only earlier outcome that is not an acceptance. */
    public function down(): void
    {
        DB::statement('alter table quotes drop constraint quotes_cancelled_check');
        $this->eachTenant(fn () => DB::table('quotes')->where('status', 'cancelled')
            ->update(['status' => 'refused', 'refused_on' => DB::raw('coalesce(refused_on, cancelled_on)')]));
        DB::statement('alter table quotes drop constraint quotes_status_check');
        DB::statement("alter table quotes add constraint quotes_status_check check (status in ('draft', 'sent', 'reminded', 'accepted', 'refused', 'expired'))");
        Schema::table('quotes', function (Blueprint $table) {
            $table->dropConstrainedForeignId('cancel_reason_id');
            $table->dropColumn(['cancelled_on', 'cancel_comment', 'cancellable_refusal']);
        });
        $this->eachTenant(fn () => DB::table('reference_items')->where('list', 'quote_cancel_reason')->delete());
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
