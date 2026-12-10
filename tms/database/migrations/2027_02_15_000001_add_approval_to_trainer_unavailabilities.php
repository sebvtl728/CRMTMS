<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 0.15.65: an unavailability entered by the trainer in « Mon planning » waits
 * for a validator (sessions.trainers.validate_unavailabilities) before it
 * counts in the planning alerts. Existing rows, entered before, are approved.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trainer_unavailabilities', function (Blueprint $table) {
            $table->string('status', 10)->default('approved');
            $table->foreignUuid('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('decided_at')->nullable();
            $table->string('refusal_reason', 200)->nullable();
        });
        DB::statement("alter table trainer_unavailabilities add constraint trainer_unavailabilities_status_check check (status in ('pending', 'approved', 'refused'))");
    }

    public function down(): void
    {
        DB::statement('alter table trainer_unavailabilities drop constraint trainer_unavailabilities_status_check');
        Schema::table('trainer_unavailabilities', function (Blueprint $table) {
            $table->dropConstrainedForeignId('decided_by');
            $table->dropColumn(['status', 'decided_at', 'refusal_reason']);
        });
    }
};
