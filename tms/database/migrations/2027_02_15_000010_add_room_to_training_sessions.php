<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The room of a session held in our premises (« Dates et lieu »), one of
 * the rooms of the organisme; without one, location_text is the free place.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('training_sessions', function (Blueprint $table): void {
            $table->foreignUuid('room_id')->nullable()->after('location_company_id')->constrained('rooms');
            $table->index('room_id');
        });
        DB::statement("alter table training_sessions add constraint training_sessions_room_check
            check (room_id is null or location_kind = 'company')");
    }

    public function down(): void
    {
        Schema::table('training_sessions', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('room_id');
        });
    }
};
