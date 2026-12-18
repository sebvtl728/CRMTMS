<?php

use App\Modules\Core\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Module Opco (connector API Convergence, lot 1): the state of each OPCO
     * configuration, the OPCO dossiers linked to the fundings of the
     * apprenticeship contracts, their instalments and the transmission of the
     * instalment invoices. No foreign key to another module's table
     * (connector_config_id, funding_id, dossier_id, invoice_id, payment_id).
     */
    public function up(): void
    {
        Schema::create('opco_connections', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->index()->constrained('tenants')->cascadeOnDelete();
            $table->uuid('connector_config_id')->unique();
            $table->date('dossiers_synced_on')->nullable();
            $table->date('invoices_synced_on')->nullable();
            $table->date('cfa_key_expires_on')->nullable();
            $table->text('last_error')->nullable();
            $table->timestampTz('last_error_at')->nullable();
            $table->timestampsTz();
        });

        Schema::create('opco_dossiers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->index()->constrained('tenants')->cascadeOnDelete();
            $table->string('connector_key', 40);
            $table->uuid('connector_config_id');
            $table->uuid('funding_id')->nullable();
            $table->uuid('dossier_id')->nullable()->index();
            $table->string('numero_interne', 50);
            $table->string('numero_externe', 50)->nullable();
            $table->string('numero_deca', 50)->nullable();
            $table->string('etat', 30);
            $table->bigInteger('engagement_cents')->nullable();
            $table->jsonb('annex_fees')->nullable();
            $table->string('linked_by', 10)->nullable();
            $table->timestampTz('synced_at')->nullable();
            $table->text('last_error')->nullable();
            $table->timestampsTz();

            $table->unique(['connector_config_id', 'numero_interne']);
        });
        DB::statement('create unique index opco_dossiers_funding_unique on opco_dossiers (funding_id) where funding_id is not null');
        DB::statement("alter table opco_dossiers add constraint opco_dossiers_linked_by_check check (linked_by is null or linked_by in ('auto', 'manual'))");

        Schema::create('opco_instalments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->index()->constrained('tenants')->cascadeOnDelete();
            $table->foreignUuid('opco_dossier_id')->constrained('opco_dossiers')->cascadeOnDelete();
            $table->integer('numero');
            $table->string('codification', 50)->default('');
            $table->date('opens_on')->nullable();
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->char('siret_cfa', 14)->nullable();
            $table->bigInteger('total_cents');
            $table->bigInteger('pedagogy_cents');
            $table->bigInteger('rqth_cents');
            $table->bigInteger('paid_cents');
            $table->bigInteger('pending_cents');
            $table->timestampTz('portal_billed_at')->nullable();
            $table->timestampTz('auto_drafted_at')->nullable();
            $table->timestampsTz();

            $table->unique(['opco_dossier_id', 'numero']);
        });

        Schema::create('opco_invoice_transmissions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->index()->constrained('tenants')->cascadeOnDelete();
            $table->uuid('invoice_id')->unique();
            $table->foreignUuid('opco_dossier_id')->constrained('opco_dossiers');
            $table->integer('instalment_numero');
            $table->string('status', 10);
            $table->string('numero_interne_facture', 50)->nullable();
            $table->string('etat', 30)->nullable();
            $table->string('reference_virement', 100)->nullable();
            $table->date('paid_on')->nullable();
            $table->bigInteger('paid_cents')->nullable();
            $table->uuid('payment_id')->nullable();
            $table->text('opco_comment')->nullable();
            $table->text('error')->nullable();
            $table->uuid('connector_run_id')->nullable();
            $table->timestampsTz();
        });
        DB::statement("alter table opco_invoice_transmissions add constraint opco_invoice_transmissions_status_check check (status in ('pending', 'sent', 'failed'))");

        foreach (['opco_connections', 'opco_dossiers', 'opco_instalments', 'opco_invoice_transmissions'] as $name) {
            Rls::enable($name);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('opco_invoice_transmissions');
        Schema::dropIfExists('opco_instalments');
        Schema::dropIfExists('opco_dossiers');
        Schema::dropIfExists('opco_connections');
    }
};
