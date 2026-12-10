<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Validation of the external trainers (0.15.x): a freelance trainer added
 * by whoever lacks sessions.trainers.approve waits (pending) until a holder
 * approves or refuses him (reason). Existing trainers are approved (default).
 * The right itself reaches the administrator through tms:permissions:sync.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trainers', function (Blueprint $table) {
            $table->string('approval', 10)->default('approved');
            $table->string('approval_reason', 500)->nullable();
            $table->foreignUuid('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('approved_at')->nullable();
        });
        DB::statement("alter table trainers add constraint trainers_approval_check check (approval in ('approved', 'pending', 'refused'))");
    }

    public function down(): void
    {
        DB::statement('alter table trainers drop constraint if exists trainers_approval_check');
        Schema::table('trainers', function (Blueprint $table) {
            $table->dropConstrainedForeignId('approved_by');
            $table->dropColumn(['approval', 'approval_reason', 'approved_at']);
        });
    }
};
