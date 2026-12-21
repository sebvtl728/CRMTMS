<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The session a complaint is about, when it is about one (archive of a session, indicator 31). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('quality_complaints', function (Blueprint $table): void {
            $table->foreignUuid('training_session_id')->nullable()->index()->constrained('training_sessions')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('quality_complaints', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('training_session_id');
        });
    }
};
