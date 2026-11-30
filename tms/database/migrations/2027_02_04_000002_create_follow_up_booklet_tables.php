<?php

use App\Modules\Core\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Follow-up booklet of a trainee (spec 2026-11-30): the pages of the centre,
 * the company and the placement parts, typed and signed by the trainee, the
 * tutor and the trainer, and the A / ECA / NA marks of the competence grid.
 * Keyed by dossier and person; person_id and placement_period_id carry no
 * foreign key (the CRM and the placement periods are guarded by the code).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('follow_up_pages', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->index()->constrained('tenants')->cascadeOnDelete();
            $table->foreignUuid('dossier_id')->constrained('dossiers')->cascadeOnDelete();
            $table->uuid('person_id');
            $table->string('part', 10);
            $table->date('month')->nullable();
            $table->uuid('placement_period_id')->nullable();
            $table->jsonb('entries')->nullable();
            $table->jsonb('observations')->nullable();
            foreach (['trainee', 'tutor'] as $signer) {
                $table->timestampTz($signer.'_signed_at')->nullable();
                $table->string($signer.'_signature_path')->nullable();
                $table->string($signer.'_signer_name')->nullable();
                $table->boolean($signer.'_paper')->default(false);
                $table->string($signer.'_ip', 45)->nullable();
                $table->string($signer.'_agent', 500)->nullable();
                $table->uuid($signer.'_link_id')->nullable();
            }
            $table->foreignUuid('visa_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('visa_at')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->index(['dossier_id', 'person_id']);
        });
        DB::statement("alter table follow_up_pages add constraint follow_up_pages_part_check check (part in ('centre', 'company', 'placement'))");
        DB::statement("alter table follow_up_pages add constraint follow_up_pages_month_check check ((part = 'placement') = (month is null))");
        DB::statement("alter table follow_up_pages add constraint follow_up_pages_period_check check ((part = 'placement') = (placement_period_id is not null))");
        DB::statement('create unique index follow_up_pages_month_unique on follow_up_pages (dossier_id, person_id, part, month) where month is not null');
        DB::statement("create unique index follow_up_pages_placement_unique on follow_up_pages (placement_period_id, dossier_id, person_id) where part = 'placement'");
        Rls::enable('follow_up_pages');

        Schema::create('follow_up_evaluations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->index()->constrained('tenants')->cascadeOnDelete();
            $table->foreignUuid('dossier_id')->constrained('dossiers')->cascadeOnDelete();
            $table->uuid('person_id');
            $table->string('skill_key', 64);
            $table->string('side', 10);
            $table->uuid('placement_period_id')->nullable();
            $table->string('level', 3);
            $table->foreignUuid('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->index(['dossier_id', 'person_id']);
        });
        DB::statement("alter table follow_up_evaluations add constraint follow_up_evaluations_check check (side in ('centre', 'company', 'placement') and level in ('A', 'ECA', 'NA'))");
        DB::statement("create unique index follow_up_evaluations_unique on follow_up_evaluations (dossier_id, person_id, skill_key, side, coalesce(placement_period_id, '00000000-0000-0000-0000-000000000000'::uuid))");
        Rls::enable('follow_up_evaluations');
    }

    public function down(): void
    {
        Schema::dropIfExists('follow_up_evaluations');
        Schema::dropIfExists('follow_up_pages');
    }
};
