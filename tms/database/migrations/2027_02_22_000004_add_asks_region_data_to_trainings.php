<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * « Demander les renseignements Région à l'info collective »: the public
 * form of an information meeting presenting this training asks the
 * situation of the candidate (Région trainee import). Off by default.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trainings', function (Blueprint $table) {
            $table->boolean('asks_region_data')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('trainings', function (Blueprint $table) {
            $table->dropColumn('asks_region_data');
        });
    }
};
