<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Marchés M6b: the administrative identity of a person asked by the Région
 * trainee import (birth name, nationality, birth country and commune, NIR).
 * Countries are ISO 3166 numeric codes (Core\Geo\Countries); the NIR is
 * encrypted by the model (13 characters, no key) and never indexed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('people', function (Blueprint $table) {
            $table->string('birth_name', 255)->nullable();
            $table->char('nationality', 3)->nullable();
            $table->char('birth_country', 3)->nullable();
            $table->string('birth_place', 255)->nullable();
            $table->char('birth_insee_code', 5)->nullable();
            $table->text('nir')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('people', function (Blueprint $table) {
            $table->dropColumn(['birth_name', 'nationality', 'birth_country', 'birth_place', 'birth_insee_code', 'nir']);
        });
    }
};
