<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The tutor of a trainee's placement (placement booklet, spec 2026-11-30
 * § 5): a person of the CRM, without foreign key (guarded by
 * Crm\Public\Fiches).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('placement_period_hosts', function (Blueprint $table) {
            $table->uuid('tutor_person_id')->nullable()->after('organisation_id');
            $table->index('tutor_person_id');
        });
    }

    public function down(): void
    {
        Schema::table('placement_period_hosts', function (Blueprint $table) {
            $table->dropIndex(['tutor_person_id']);
            $table->dropColumn('tutor_person_id');
        });
    }
};
