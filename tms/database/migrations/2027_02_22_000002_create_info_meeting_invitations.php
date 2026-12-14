<?php

use App\Modules\Core\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The personal link of a candidature registered to an information meeting
 * (« Faire remplir sa fiche »): one per meeting and candidature, sent by
 * e-mail, printed on a convocation or shown as a QR code; the same link for
 * the three, closed once the record is sent. The record received keeps its
 * candidature (info_meeting_entries.candidature_id).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('info_meeting_invitations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->index()->constrained('tenants')->cascadeOnDelete();
            $table->foreignUuid('info_meeting_id')->constrained('info_meetings')->cascadeOnDelete();
            $table->foreignUuid('candidature_id')->constrained('candidatures')->cascadeOnDelete();
            $table->char('token_hash', 64)->unique();
            $table->text('token_encrypted');
            $table->timestampTz('expires_at');
            $table->string('email_status', 10)->nullable();
            $table->timestampTz('emailed_at')->nullable();
            $table->string('email_error', 200)->nullable();
            $table->timestampTz('submitted_at')->nullable();
            $table->timestampsTz();

            $table->unique(['info_meeting_id', 'candidature_id']);
        });
        Rls::enable('info_meeting_invitations');

        Schema::table('info_meeting_entries', function (Blueprint $table) {
            $table->foreignUuid('candidature_id')->nullable()->after('info_meeting_id')->constrained('candidatures')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('info_meeting_entries', function (Blueprint $table) {
            $table->dropConstrainedForeignId('candidature_id');
        });
        Schema::dropIfExists('info_meeting_invitations');
    }
};
