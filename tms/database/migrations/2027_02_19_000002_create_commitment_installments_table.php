<?php

use App\Modules\Core\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Marchés M4 (spec 2026-12-11-marches-m4-facturation-design): the company
 * that invoices a commitment, and the schedule of a commitment billed by
 * « avance – acomptes – solde » (each instalment an amount or a percent of
 * the maximum amount; invoiced through Finance, draft key
 * « installment:<id> »).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('public_commitments', function (Blueprint $table) {
            $table->foreignUuid('company_id')->nullable()->constrained('companies');
        });

        Schema::create('commitment_installments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->index()->constrained('tenants')->cascadeOnDelete();
            $table->foreignUuid('commitment_id')->constrained('public_commitments')->cascadeOnDelete();
            $table->string('label', 120);
            $table->date('due_on');
            $table->bigInteger('amount')->nullable();
            $table->decimal('percent', 5, 2)->nullable();
            $table->integer('position');
            $table->timestampsTz();
            $table->index(['commitment_id', 'position']);
        });
        DB::statement('alter table commitment_installments add constraint commitment_installments_amount_check check ((amount is null) <> (percent is null) and (amount is null or amount > 0) and (percent is null or (percent > 0 and percent <= 100)))');
        Rls::enable('commitment_installments');
    }

    public function down(): void
    {
        Schema::dropIfExists('commitment_installments');
        Schema::table('public_commitments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('company_id');
        });
    }
};
