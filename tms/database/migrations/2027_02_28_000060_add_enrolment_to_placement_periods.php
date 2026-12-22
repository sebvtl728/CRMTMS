<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A placement period of one trainee only (stage individuel): null = common
 * to the session, else the enrolment it belongs to.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('placement_periods', function (Blueprint $table) {
            $table->foreignUuid('enrolment_id')->nullable()->after('training_session_id')->constrained('enrolments')->cascadeOnDelete();
            $table->index('enrolment_id');
        });
    }

    public function down(): void
    {
        Schema::table('placement_periods', function (Blueprint $table) {
            $table->dropConstrainedForeignId('enrolment_id');
        });
    }
};
