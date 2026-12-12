<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Invoices of a public commitment (Marches M4, spec 2026-12-11): origin
     * « commitment », without dossier, issued from the commitment page. The
     * commitment is named by its id (no foreign key: Finance never names the
     * tables of Marches) and its label is printed on the piece. Each line
     * records what it settles (match_key: lot, session, unit) and how much
     * (match_quantity: minutes or places, the quantity computed, never the
     * one changed by hand), so that nothing is invoiced twice.
     */
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->uuid('commitment_id')->nullable();
            $table->string('commitment_label', 200)->nullable();
            // What a commitment draft bills (« period:2027-01:2027-02:lot:<id> »…): one open draft per commitment and key.
            $table->string('draft_key', 120)->nullable();
        });
        DB::statement('alter table invoices drop constraint invoices_origin_check');
        DB::statement('alter table invoices drop constraint invoices_origin_dossier_check');
        DB::statement("alter table invoices add constraint invoices_origin_check check (origin in ('dossier', 'free', 'commitment'))");
        DB::statement("alter table invoices add constraint invoices_origin_dossier_check check ((origin = 'dossier') = (dossier_id is not null))");
        DB::statement("alter table invoices add constraint invoices_commitment_check check ((origin = 'commitment') = (commitment_id is not null))");
        DB::statement('create index invoices_commitment_id_index on invoices (commitment_id) where commitment_id is not null');
        DB::statement("create unique index invoices_commitment_draft_unique on invoices (tenant_id, commitment_id, draft_key) where status = 'draft' and draft_key is not null");

        Schema::table('invoice_lines', function (Blueprint $table) {
            $table->string('match_key', 120)->nullable();
            $table->bigInteger('match_quantity')->nullable();
        });
        DB::statement('create index invoice_lines_match_key_index on invoice_lines (match_key) where match_key is not null');
    }

    public function down(): void
    {
        if (DB::table('invoices')->where('origin', 'commitment')->exists()) {
            throw new RuntimeException('Des factures de marché existent : retour arrière impossible.');
        }
        DB::statement('drop index if exists invoice_lines_match_key_index');
        Schema::table('invoice_lines', function (Blueprint $table) {
            $table->dropColumn(['match_key', 'match_quantity']);
        });
        DB::statement('drop index if exists invoices_commitment_draft_unique');
        DB::statement('drop index if exists invoices_commitment_id_index');
        DB::statement('alter table invoices drop constraint if exists invoices_commitment_check');
        DB::statement('alter table invoices drop constraint invoices_origin_check');
        DB::statement("alter table invoices add constraint invoices_origin_check check (origin in ('dossier', 'free'))");
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropColumn(['commitment_id', 'commitment_label', 'draft_key']);
        });
    }
};
