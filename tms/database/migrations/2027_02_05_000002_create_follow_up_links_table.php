<?php

use App\Modules\Core\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The personal links of the follow-up booklet (spec 2026-11-30 § 5): one
 * open link per page and signer (trainee or tutor), 40 random characters of
 * which only the SHA-256 is kept, 30 days of Paris, the e-mail of the fiche
 * frozen on the link, then a 6-digit e-mailed code (HMAC). person_id carries
 * no foreign key (a person of the CRM, guarded by the code).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('follow_up_links', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->index()->constrained('tenants')->cascadeOnDelete();
            $table->foreignUuid('follow_up_page_id')->constrained('follow_up_pages')->cascadeOnDelete();
            $table->string('signer', 10);
            $table->uuid('person_id')->index();
            $table->string('email')->nullable();
            $table->string('signer_name')->nullable();
            $table->string('token_hash', 64)->unique();
            $table->timestampTz('expires_at');
            $table->timestampTz('sent_at')->nullable();
            $table->timestampTz('closed_at')->nullable();
            $table->string('code_hash', 64)->nullable();
            $table->timestampTz('code_expires_at')->nullable();
            $table->timestampTz('code_sent_at')->nullable();
            $table->unsignedSmallInteger('code_tries')->default(0);
            $table->string('email_status', 10)->default('pending');
            $table->string('email_error_code', 20)->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->index(['follow_up_page_id', 'signer']);
        });
        DB::statement("alter table follow_up_links add constraint follow_up_links_signer_check check (signer in ('trainee', 'tutor'))");
        DB::statement('create unique index follow_up_links_one_open on follow_up_links (follow_up_page_id, signer) where closed_at is null');
        Rls::enable('follow_up_links');
    }

    public function down(): void
    {
        Schema::dropIfExists('follow_up_links');
    }
};
