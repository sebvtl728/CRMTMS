<?php

use App\Modules\Core\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The booklet filled from the séance (spec 2026-12-20 « depuis la séance »
 * § 10): the work done and the competences seen, once per séance for the
 * whole group; one short observation per trainee; on a centre page, the
 * frozen copy of the séances the trainee signed or the trainer visaed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('seance_journals', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->index()->constrained('tenants')->cascadeOnDelete();
            $table->foreignUuid('seance_id')->unique()->constrained('seances')->cascadeOnDelete();
            $table->text('work')->nullable();
            $table->jsonb('competences');
            $table->unsignedInteger('revision')->default(0);
            $table->foreignUuid('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
        });
        Rls::enable('seance_journals');

        Schema::create('seance_observations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->index()->constrained('tenants')->cascadeOnDelete();
            $table->foreignUuid('seance_id')->constrained('seances')->cascadeOnDelete();
            $table->foreignUuid('dossier_id')->constrained('dossiers')->cascadeOnDelete();
            $table->uuid('person_id')->index();
            $table->text('text');
            $table->foreignUuid('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->unique(['seance_id', 'dossier_id', 'person_id']);
            $table->index(['dossier_id', 'person_id']);
        });
        Rls::enable('seance_observations');

        Schema::table('follow_up_pages', function (Blueprint $table) {
            $table->jsonb('journal')->nullable();
            $table->string('journal_hash', 64)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('follow_up_pages', function (Blueprint $table) {
            $table->dropColumn(['journal', 'journal_hash']);
        });
        Schema::dropIfExists('seance_observations');
        Schema::dropIfExists('seance_journals');
    }
};
