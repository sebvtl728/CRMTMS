<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Instalment drafts of a dossier funding (an OPCO's schedule, Finance\Public\InstalmentInvoices):
     * one open draft per instalment (draft_key), several instalments of one
     * funding open at once; the ordinary drafts keep one per dossier,
     * recipient and kind.
     */
    public function up(): void
    {
        DB::statement('drop index if exists invoices_one_open_draft');
        DB::statement("create unique index invoices_one_open_draft on invoices (dossier_id, recipient_key, kind) where status = 'draft' and draft_key is null");
        DB::statement("create unique index invoices_instalment_draft_unique on invoices (dossier_id, recipient_key, draft_key) where status = 'draft' and draft_key is not null and origin = 'dossier'");
    }

    public function down(): void
    {
        if (DB::table('invoices')->where('origin', 'dossier')->where('status', 'draft')->whereNotNull('draft_key')->exists()) {
            throw new RuntimeException('Des brouillons d\'échéance existent : supprimez-les avant de revenir en arrière.');
        }
        DB::statement('drop index if exists invoices_instalment_draft_unique');
        DB::statement('drop index if exists invoices_one_open_draft');
        DB::statement("create unique index invoices_one_open_draft on invoices (dossier_id, recipient_key, kind) where status = 'draft'");
    }
};
