<?php

use App\Modules\Core\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Marchés publics (M3, spec 2026-12-11-marches-m3-appels-d-offres): an
 * appel d'offres is a CRM opportunity of kind « tender » plus its own data:
 * consultation, lots and their result, groupement, response documents. The
 * opportunity and organisation foreign keys are constraints only: Marches
 * reads them through the CRM public services.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenders', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->index()->constrained('tenants')->cascadeOnDelete();
            $table->foreignUuid('opportunity_id')->unique()->constrained('opportunities')->cascadeOnDelete();
            $table->string('consultation_ref', 100)->nullable();
            $table->text('subject')->nullable();
            $table->string('platform_url', 500)->nullable();
            $table->timestampTz('deadline_at')->nullable();
            $table->date('answer_expected_on')->nullable();
            $table->foreignUuid('own_role_id')->nullable()->constrained('reference_items');
            $table->foreignUuid('commitment_id')->nullable()->constrained('public_commitments')->nullOnDelete();
            $table->jsonb('deadline_notice_sent')->default('[]');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->softDeletesTz();
            $table->index(['tenant_id', 'deadline_at']);
        });
        Rls::enable('tenders');

        Schema::create('tender_lots', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->index()->constrained('tenants')->cascadeOnDelete();
            $table->foreignUuid('tender_id')->constrained('tenders')->cascadeOnDelete();
            $table->string('number', 20);
            $table->string('title', 200);
            $table->decimal('amount', 12, 2)->nullable();
            $table->foreignUuid('result_id')->constrained('reference_items');
            $table->timestampsTz();
            $table->index('tender_id');
            $table->unique(['tender_id', 'number']);
        });
        DB::statement('alter table tender_lots add constraint tender_lots_amount_check check (amount is null or amount >= 0)');
        Rls::enable('tender_lots');

        Schema::create('tender_members', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->index()->constrained('tenants')->cascadeOnDelete();
            $table->foreignUuid('tender_id')->constrained('tenders')->cascadeOnDelete();
            $table->foreignUuid('organisation_id')->constrained('organisations');
            $table->foreignUuid('role_id')->constrained('reference_items');
            $table->decimal('share', 5, 2)->nullable();
            $table->timestampsTz();
            $table->unique(['tender_id', 'organisation_id']);
        });
        DB::statement('alter table tender_members add constraint tender_members_share_check check (share is null or (share >= 0 and share <= 100))');
        Rls::enable('tender_members');

        Schema::create('tender_documents', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->index()->constrained('tenants')->cascadeOnDelete();
            $table->foreignUuid('tender_id')->constrained('tenders')->cascadeOnDelete();
            $table->foreignUuid('type_id')->constrained('reference_items');
            $table->boolean('provided')->default(false);
            $table->string('path', 500)->nullable();
            $table->string('original_name', 255)->nullable();
            $table->text('comment')->nullable();
            $table->timestampsTz();
            $table->unique(['tender_id', 'type_id']);
        });
        Rls::enable('tender_documents');
    }

    public function down(): void
    {
        Schema::dropIfExists('tender_documents');
        Schema::dropIfExists('tender_members');
        Schema::dropIfExists('tender_lots');
        Schema::dropIfExists('tenders');
    }
};
