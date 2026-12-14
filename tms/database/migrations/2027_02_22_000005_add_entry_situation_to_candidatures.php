<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The situation of the candidate at entry (Marchés M6b): asked once, early
 * (info meeting form or candidature page), reused by the Région form of the
 * enrolment. Booleans null until answered; lists are Région reference items.
 */
return new class extends Migration
{
    private const LISTS = [
        'last_class_id', 'certification_id', 'certification_level_id', 'socio_category_id',
        'contract_type_id', 'contract_duration_id', 'professional_domain_id',
    ];

    public function up(): void
    {
        Schema::table('candidatures', function (Blueprint $table) {
            $table->boolean('france_travail_registered')->nullable();
            $table->date('france_travail_registered_on')->nullable();
            $table->boolean('are_beneficiary')->nullable();
            $table->boolean('rsa_beneficiary')->nullable();
            $table->boolean('aah_beneficiary')->nullable();
            $table->boolean('other_allowance_beneficiary')->nullable();
            $table->boolean('recent_school_leaver')->nullable();
            $table->smallInteger('last_class_year')->nullable();
            $table->smallInteger('certification_year')->nullable();
            $table->string('last_job_title', 255)->nullable();
            $table->smallInteger('contract_end_year')->nullable();
            foreach (self::LISTS as $column) {
                $table->foreignUuid($column)->nullable()->constrained('reference_items');
            }
        });
    }

    public function down(): void
    {
        Schema::table('candidatures', function (Blueprint $table) {
            foreach (self::LISTS as $column) {
                $table->dropConstrainedForeignId($column);
            }
            $table->dropColumn([
                'france_travail_registered', 'france_travail_registered_on', 'are_beneficiary', 'rsa_beneficiary', 'aah_beneficiary',
                'other_allowance_beneficiary', 'recent_school_leaver', 'last_class_year', 'certification_year', 'last_job_title', 'contract_end_year',
            ]);
        });
    }
};
