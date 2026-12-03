<?php

use App\Modules\Core\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Billing rules of a funder (Finance › Financeurs, spec 2026-11-30 § 2.2):
 * one row per entreprise fiche of the CRM, created at the first change.
 * The fiche stays the funder's identity; the row goes with it (cascade).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('funder_profiles', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->index()->constrained('tenants')->cascadeOnDelete();
            $table->foreignUuid('organisation_id')->constrained('organisations')->cascadeOnDelete();
            $table->boolean('pays_directly')->default(true);
            $table->boolean('chorus_pro')->default(false);
            $table->char('chorus_siret', 14)->nullable();
            $table->string('chorus_service_code', 60)->nullable();
            $table->smallInteger('payment_terms_days')->nullable();
            $table->text('required_documents')->nullable();
            $table->string('billing_contact_name', 200)->nullable();
            $table->string('billing_contact_email', 255)->nullable();
            $table->string('billing_contact_phone', 30)->nullable();
            $table->text('notes')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'organisation_id']);
        });
        DB::statement('alter table funder_profiles add constraint funder_profiles_terms_check check (payment_terms_days is null or payment_terms_days between 0 and 120)');
        Rls::enable('funder_profiles');
    }

    public function down(): void
    {
        Schema::dropIfExists('funder_profiles');
    }
};
