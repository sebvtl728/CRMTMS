<?php

use App\Modules\Core\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The company visits of the trainer to an apprentice (spec 2026-11-30 § 5,
 * step 3): date, points discussed, trainer; the parcours of a person in a
 * dossier, as the pages. person_id carries no foreign key (a person of the
 * CRM, guarded by the code). Deleted softly.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('follow_up_visits', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->index()->constrained('tenants')->cascadeOnDelete();
            $table->foreignUuid('dossier_id')->constrained('dossiers')->cascadeOnDelete();
            $table->uuid('person_id');
            $table->date('visited_on');
            $table->text('points')->nullable();
            $table->foreignUuid('trainer_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->softDeletesTz();
            $table->index(['dossier_id', 'person_id']);
        });
        Rls::enable('follow_up_visits');
    }

    public function down(): void
    {
        Schema::dropIfExists('follow_up_visits');
    }
};
