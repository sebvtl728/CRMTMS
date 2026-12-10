<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Planned session dates of a quote line (printed on the quote): a start,
 * and an end on or after it; an end never goes without a start.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('quote_lines', function (Blueprint $table): void {
            $table->date('session_start_on')->nullable()->after('description');
            $table->date('session_end_on')->nullable()->after('session_start_on');
        });
        DB::statement('alter table quote_lines add constraint quote_lines_session_dates_check
            check (session_end_on is null or (session_start_on is not null and session_end_on >= session_start_on))');
    }

    public function down(): void
    {
        DB::statement('alter table quote_lines drop constraint if exists quote_lines_session_dates_check');
        Schema::table('quote_lines', function (Blueprint $table): void {
            $table->dropColumn(['session_start_on', 'session_end_on']);
        });
    }
};
