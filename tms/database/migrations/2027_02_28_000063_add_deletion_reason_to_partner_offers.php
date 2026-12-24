<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * CRM › Partenaires: the reason given when an offer in use is deleted with
 * its sales (right « Supprimer les formations partenaires »).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('partner_offers', function (Blueprint $table): void {
            $table->string('deletion_reason', 500)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('partner_offers', function (Blueprint $table): void {
            $table->dropColumn('deletion_reason');
        });
    }
};
