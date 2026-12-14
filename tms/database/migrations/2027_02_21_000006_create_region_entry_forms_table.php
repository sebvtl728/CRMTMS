<?php

use App\Modules\Core\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Marchés M6b: the Région form of an enrolment funded by a lot of a Région
 * commitment (the data of the trainee import the CRM does not hold). One per
 * enrolment; the booleans are null until answered.
 */
return new class extends Migration
{
    private const LISTS = [
        'street_extension_id', 'street_type_id', 'general_objective_id', 'professional_situation_id', 'boe_id',
        'school_level_id', 'last_class_id', 'certification_id', 'certification_level_id', 'socio_category_id',
        'contract_type_id', 'contract_duration_id', 'professional_domain_id', 'public_category_id',
        'remuneration_type_id', 'social_protection_id',
    ];

    public function up(): void
    {
        Schema::create('region_entry_forms', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->index()->constrained('tenants')->cascadeOnDelete();
            $table->foreignUuid('enrolment_id')->unique()->constrained('enrolments')->cascadeOnDelete();
            $table->foreignUuid('person_id')->index()->constrained('people');
            $table->string('street_number', 5)->nullable();
            $table->string('street_label', 255)->nullable();
            $table->string('address_complement', 255)->nullable();
            $table->string('address_mention', 255)->nullable();
            $table->char('postal_code', 5)->nullable();
            $table->string('city', 100)->nullable();
            $table->string('cedex', 5)->nullable();
            $table->char('insee_code', 5)->nullable();
            $table->string('other_info', 255)->nullable();
            $table->boolean('france_travail_registered')->nullable();
            $table->date('france_travail_registered_on')->nullable();
            $table->string('france_travail_regional_id', 15)->nullable();
            $table->string('france_travail_national_id', 15)->nullable();
            $table->string('ale_code', 15)->nullable();
            $table->boolean('are_beneficiary')->nullable();
            $table->boolean('other_allowance_beneficiary')->nullable();
            $table->boolean('rsa_beneficiary')->nullable();
            $table->boolean('aah_beneficiary')->nullable();
            $table->boolean('recent_school_leaver')->nullable();
            $table->smallInteger('last_class_year')->nullable();
            $table->smallInteger('certification_year')->nullable();
            $table->string('last_job_title', 255)->nullable();
            $table->smallInteger('contract_end_year')->nullable();
            $table->boolean('remunerated')->nullable();
            foreach (self::LISTS as $column) {
                $table->foreignUuid($column)->nullable()->constrained('reference_items');
            }
            $table->timestampTz('saved_at')->nullable();
            $table->timestampTz('completed_at')->nullable();
            $table->timestampTz('exported_at')->nullable();
            $table->foreignUuid('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
        });
        Rls::enable('region_entry_forms');
    }

    public function down(): void
    {
        Schema::dropIfExists('region_entry_forms');
    }
};
