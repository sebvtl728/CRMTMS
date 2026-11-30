<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * When a centre row of the apprenticeship booklet was taken over into the
 * follow-up booklet (tms:booklets:migrate): a row taken over is never read
 * again by the take-over, so a later edit in the follow-up booklet (a visa
 * removed, a week cleared) is never undone.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['booklet_months', 'booklet_evaluations'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->timestampTz('taken_over_at')->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach (['booklet_months', 'booklet_evaluations'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropColumn('taken_over_at');
            });
        }
    }
};
