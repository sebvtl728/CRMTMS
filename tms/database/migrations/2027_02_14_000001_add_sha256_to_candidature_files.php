<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * sha256 of a file Octopus-ERP produced itself (the interview report PDF):
 * the archive is served only when its content still matches. Null for the
 * uploaded files.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('candidature_files', function (Blueprint $table) {
            $table->char('sha256', 64)->nullable()->after('path');
        });
    }

    public function down(): void
    {
        Schema::table('candidature_files', function (Blueprint $table) {
            $table->dropColumn('sha256');
        });
    }
};
