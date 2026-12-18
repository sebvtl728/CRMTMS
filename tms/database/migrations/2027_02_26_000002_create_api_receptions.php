<?php

use App\Modules\Core\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Admissions: what the external API received (a candidature from a web
     * site, the lines of a trainee list), waiting for a manager to check it.
     * The identity is encrypted in « data »; the person and the candidature
     * are created only at validation.
     */
    public function up(): void
    {
        Schema::create('api_receptions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('kind', 20);
            $table->uuid('batch_id')->nullable()->index();
            $table->string('batch_ref', 100)->nullable();
            $table->foreignUuid('api_key_id')->constrained('api_keys')->restrictOnDelete();
            $table->string('external_ref', 100)->nullable();
            $table->uuid('training_id')->nullable();
            $table->uuid('training_session_id')->nullable();
            // The training's DAS at reception: the review queue is scoped by it.
            $table->foreignUuid('das_id')->nullable()->constrained('reference_items');
            $table->text('data')->nullable();
            $table->string('status', 10)->default('pending');
            $table->timestampTz('consent_at');
            $table->timestampTz('received_at');
            $table->foreignUuid('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('reviewed_at')->nullable();
            $table->string('discard_reason', 300)->nullable();
            $table->uuid('person_id')->nullable()->index();
            $table->uuid('candidature_id')->nullable();
            $table->timestampsTz();
            $table->index(['tenant_id', 'status', 'das_id']);
            $table->index(['api_key_id', 'batch_ref']);
        });
        DB::statement("alter table api_receptions add constraint api_receptions_kind_check check (kind in ('candidature', 'trainee_list'))");
        DB::statement("alter table api_receptions add constraint api_receptions_status_check check (status in ('pending', 'validated', 'discarded'))");
        DB::statement("create unique index api_receptions_candidature_ref_unique on api_receptions (api_key_id, external_ref) where kind = 'candidature' and external_ref is not null");
        Rls::enable('api_receptions');
    }

    public function down(): void
    {
        Schema::dropIfExists('api_receptions');
    }
};
