<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Marchés, forfait par session (spec 2026-12-15 § 4.1, § 4.4): the sessions
 * planned in a lot and the cancellation fee rate (percent of the lot price)
 * billed for a session cancelled by the buyer before it starts.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('commitment_lots', function (Blueprint $table) {
            $table->integer('sessions')->nullable();
            $table->decimal('cancellation_rate', 5, 2)->nullable();
        });
        DB::statement('alter table commitment_lots add constraint commitment_lots_session_pricing_check check ((sessions is null or sessions >= 0) and (cancellation_rate is null or cancellation_rate between 0 and 100))');
    }

    public function down(): void
    {
        DB::statement('alter table commitment_lots drop constraint if exists commitment_lots_session_pricing_check');
        Schema::table('commitment_lots', function (Blueprint $table) {
            $table->dropColumn(['sessions', 'cancellation_rate']);
        });
    }
};
