<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Positioning test of one candidature: null follows its training, true or
 * false forces it (« Pas de test pour ce candidat »).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('candidatures', function (Blueprint $table) {
            $table->boolean('positioning_required')->nullable()->after('positioning_result');
        });
    }

    public function down(): void
    {
        Schema::table('candidatures', function (Blueprint $table) {
            $table->dropColumn('positioning_required');
        });
    }
};
