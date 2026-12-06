<?php

use App\Modules\Core\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Information meetings (« infos collectives ») of the Admissions module:
     * the meeting (DAS, trainings presented, public link: sha256 of the token
     * only), and the records received from the attendees, kept encrypted
     * until a manager validates (person + candidatures) or discards them.
     */
    public function up(): void
    {
        Schema::create('info_meetings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->index()->constrained('tenants')->cascadeOnDelete();
            $table->string('title', 150);
            $table->foreignUuid('das_id')->constrained('reference_items')->restrictOnDelete();
            $table->foreignUuid('origin_id')->nullable()->constrained('reference_items')->restrictOnDelete();
            $table->foreignUuid('responsible_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('starts_at');
            $table->timestampTz('ends_at');
            $table->string('location', 200)->nullable();
            $table->char('token_hash', 64)->nullable()->unique();
            $table->text('token_encrypted')->nullable();
            $table->timestampTz('link_closed_at')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->softDeletesTz();

            $table->index(['tenant_id', 'starts_at']);
        });
        DB::statement('ALTER TABLE info_meetings ADD CONSTRAINT info_meetings_period_check CHECK (ends_at > starts_at)');
        Rls::enable('info_meetings');

        Schema::create('info_meeting_trainings', function (Blueprint $table) {
            $table->id('position');
            $table->foreignUuid('tenant_id')->index()->constrained('tenants')->cascadeOnDelete();
            $table->foreignUuid('info_meeting_id')->constrained('info_meetings')->cascadeOnDelete();
            $table->foreignUuid('training_id')->constrained('trainings')->restrictOnDelete();
            $table->unique(['info_meeting_id', 'training_id']);
            $table->index('training_id');
        });
        Rls::enable('info_meeting_trainings');

        Schema::create('info_meeting_entries', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->index()->constrained('tenants')->cascadeOnDelete();
            $table->foreignUuid('info_meeting_id')->constrained('info_meetings')->cascadeOnDelete();
            $table->string('status', 10)->default('pending');
            $table->string('source', 10);
            $table->text('data')->nullable();
            $table->timestampTz('consent_at');
            $table->timestampTz('submitted_at');
            $table->foreignUuid('entered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('reviewed_at')->nullable();
            $table->string('discard_reason', 300)->nullable();
            $table->uuid('person_id')->nullable()->index();
            $table->jsonb('candidature_ids')->default('[]');
            $table->timestampsTz();

            $table->index(['info_meeting_id', 'status']);
        });
        DB::statement("ALTER TABLE info_meeting_entries ADD CONSTRAINT info_meeting_entries_status_check CHECK (status IN ('pending', 'validated', 'discarded'))");
        DB::statement("ALTER TABLE info_meeting_entries ADD CONSTRAINT info_meeting_entries_source_check CHECK (source IN ('public', 'staff'))");
        Rls::enable('info_meeting_entries');
    }

    public function down(): void
    {
        Schema::dropIfExists('info_meeting_entries');
        Schema::dropIfExists('info_meeting_trainings');
        Schema::dropIfExists('info_meetings');
    }
};
