<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The RNCP and RS codes printed under a training line, stored when the quote
 * is sent (list of strings). Null on a draft and on every quote sent before.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('quote_lines', function (Blueprint $table): void {
            $table->jsonb('certifications')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('quote_lines', function (Blueprint $table): void {
            $table->dropColumn('certifications');
        });
    }
};
