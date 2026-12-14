<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A new candidature registered to a planned or running information meeting
 * (« infos collectives »), and whether the candidate came: present, absent,
 * null while not marked. One meeting per candidature. The table already has
 * its tenant and RLS.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('candidatures', function (Blueprint $table) {
            $table->foreignUuid('info_meeting_id')->nullable()->after('origin_id')->constrained('info_meetings')->nullOnDelete();
            $table->string('info_meeting_attendance', 10)->nullable()->after('info_meeting_id');
            $table->index('info_meeting_id');
        });
    }

    public function down(): void
    {
        Schema::table('candidatures', function (Blueprint $table) {
            $table->dropConstrainedForeignId('info_meeting_id');
            $table->dropColumn('info_meeting_attendance');
        });
    }
};
