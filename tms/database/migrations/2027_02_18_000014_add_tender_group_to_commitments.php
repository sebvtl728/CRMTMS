<?php

use App\Modules\Core\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Marchés publics (M3 § 8.3): the groupement of a commitment (the role of the
 * organisme, the other members and their share), copied from a won appel
 * d'offres or typed on the commitment; one commitment per appel d'offres
 * (tenders.commitment_id, unique).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('public_commitments', function (Blueprint $table) {
            $table->foreignUuid('own_role_id')->nullable()->after('billing_mode_id')->constrained('reference_items');
        });
        DB::statement('create unique index tenders_commitment_unique on tenders (commitment_id) where commitment_id is not null');

        Schema::create('commitment_members', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->index()->constrained('tenants')->cascadeOnDelete();
            $table->foreignUuid('commitment_id')->constrained('public_commitments')->cascadeOnDelete();
            $table->foreignUuid('organisation_id')->constrained('organisations');
            $table->foreignUuid('role_id')->constrained('reference_items');
            $table->decimal('share', 5, 2)->nullable();
            $table->timestampsTz();
            $table->unique(['commitment_id', 'organisation_id']);
        });
        DB::statement('alter table commitment_members add constraint commitment_members_share_check check (share is null or (share >= 0 and share <= 100))');
        Rls::enable('commitment_members');
    }

    public function down(): void
    {
        Schema::dropIfExists('commitment_members');
        DB::statement('drop index if exists tenders_commitment_unique');
        Schema::table('public_commitments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('own_role_id');
        });
    }
};
