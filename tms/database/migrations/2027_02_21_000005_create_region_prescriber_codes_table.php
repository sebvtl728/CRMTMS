<?php

use App\Modules\Core\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Marchés M6b: the Région prescriber code of an organisation (prescriber
 * type, department, key of the Région list), written in the trainee import.
 * One per organisation.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('region_prescriber_codes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->index()->constrained('tenants')->cascadeOnDelete();
            $table->foreignUuid('organisation_id')->unique()->constrained('organisations')->cascadeOnDelete();
            $table->foreignUuid('prescriber_type_id')->constrained('reference_items');
            $table->char('department', 2)->nullable();
            $table->string('region_key', 20)->nullable();
            $table->foreignUuid('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
        });
        Rls::enable('region_prescriber_codes');
    }

    public function down(): void
    {
        Schema::dropIfExists('region_prescriber_codes');
    }
};
