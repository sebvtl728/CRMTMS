<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Marchés M5: the prescription number and date of an oriented candidate (with its prescriber). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('candidatures', function (Blueprint $table) {
            $table->string('prescription_number', 50)->nullable();
            $table->date('prescribed_on')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('candidatures', function (Blueprint $table) {
            $table->dropColumn(['prescription_number', 'prescribed_on']);
        });
    }
};
