<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The session a training line of a quote is for (optional): its dates are the
 * line's, its planning is joined to the quote. A session deleted for good
 * leaves the line with its dates.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('quote_lines', function (Blueprint $table): void {
            $table->foreignUuid('training_session_id')->nullable()->index()->constrained('training_sessions')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('quote_lines', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('training_session_id');
        });
    }
};
