<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Marchés M6b: what the Région trainee import needs of a commitment
 * (« Export plateforme Région »), of its lots (AGORA, convention number,
 * default general objective, remuneration) and of a filed session (the
 * Région action number).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('public_commitments', function (Blueprint $table) {
            $table->boolean('region_export')->default(false);
        });
        Schema::table('commitment_lots', function (Blueprint $table) {
            $table->boolean('region_agora')->default(true);
            $table->string('region_contract_number', 50)->nullable();
            $table->foreignUuid('region_general_objective_id')->nullable()->constrained('reference_items');
            $table->boolean('region_remuneration_open')->default(false);
        });
        Schema::table('commitment_session_links', function (Blueprint $table) {
            $table->string('region_action_number', 50)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('commitment_session_links', fn (Blueprint $table) => $table->dropColumn('region_action_number'));
        Schema::table('commitment_lots', function (Blueprint $table) {
            $table->dropConstrainedForeignId('region_general_objective_id');
            $table->dropColumn(['region_agora', 'region_contract_number', 'region_remuneration_open']);
        });
        Schema::table('public_commitments', fn (Blueprint $table) => $table->dropColumn('region_export'));
    }
};
