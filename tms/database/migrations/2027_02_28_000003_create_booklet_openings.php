<?php

use App\Modules\Core\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The signed opening of the apprenticeship booklet (spec 2026-12-20 § 6):
 * the booklet of a parcours with the frozen copy of its template, and one
 * commitment per signer (his link, then what he signed). The alternance
 * contract says who signs for the company.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('follow_up_booklets', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->index()->constrained('tenants')->cascadeOnDelete();
            $table->foreignUuid('dossier_id')->constrained('dossiers')->cascadeOnDelete();
            $table->uuid('person_id')->index();
            $table->foreignUuid('template_id')->nullable()->constrained('follow_up_templates')->nullOnDelete();
            $table->jsonb('content');
            $table->date('opened_on');
            $table->timestampTz('visa_at')->nullable();
            $table->foreignUuid('visa_by')->nullable()->constrained('users')->nullOnDelete();
            $table->jsonb('archives');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->unique(['dossier_id', 'person_id']);
        });
        Rls::enable('follow_up_booklets');

        Schema::create('follow_up_commitments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->index()->constrained('tenants')->cascadeOnDelete();
            $table->foreignUuid('booklet_id')->index()->constrained('follow_up_booklets')->cascadeOnDelete();
            $table->jsonb('covers');
            // Null for the legal representative, who is not a person of the CRM.
            $table->uuid('person_id')->nullable()->index();
            $table->string('signer_name')->nullable();
            $table->string('signer_title', 100)->nullable();
            $table->string('email')->nullable();
            $table->string('token_hash', 64)->nullable()->unique();
            $table->timestampTz('expires_at')->nullable();
            $table->timestampTz('first_sent_at')->nullable();
            $table->timestampTz('sent_at')->nullable();
            $table->string('code_hash', 64)->nullable();
            $table->timestampTz('code_expires_at')->nullable();
            $table->timestampTz('code_sent_at')->nullable();
            $table->unsignedSmallInteger('code_tries')->default(0);
            $table->string('email_status', 10)->nullable();
            $table->string('email_error_code', 20)->nullable();
            $table->text('note')->nullable();
            $table->timestampTz('note_at')->nullable();
            $table->string('mode', 10)->nullable();
            $table->timestampTz('signed_at')->nullable();
            $table->jsonb('documents')->nullable();
            $table->string('documents_hash', 64)->nullable();
            $table->string('signature_path')->nullable();
            $table->string('ip', 45)->nullable();
            $table->string('agent', 500)->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
        });
        DB::statement("alter table follow_up_commitments add constraint follow_up_commitments_mode_check check (mode in ('online', 'on_site', 'paper'))");
        DB::statement('alter table follow_up_commitments add constraint follow_up_commitments_signed_check check ((mode is null) = (signed_at is null))');
        Rls::enable('follow_up_commitments');

        Schema::table('alternance_contracts', function (Blueprint $table) {
            $table->foreignUuid('employer_signer_person_id')->nullable()->constrained('people');
            $table->index('employer_signer_person_id');
        });
    }

    public function down(): void
    {
        Schema::table('alternance_contracts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('employer_signer_person_id');
        });
        Schema::dropIfExists('follow_up_commitments');
        Schema::dropIfExists('follow_up_booklets');
    }
};
