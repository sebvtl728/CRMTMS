<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The modules of the training of a quote line, frozen when the draft is
 * written: ordered list of {module_id, title, hours}, hours typed for the
 * quote (decimal string or null), never the catalogue durations.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('quote_lines', function (Blueprint $table): void {
            $table->jsonb('modules')->nullable()->after('session_end_on');
        });
    }

    public function down(): void
    {
        Schema::table('quote_lines', function (Blueprint $table): void {
            $table->dropColumn('modules');
        });
    }
};
