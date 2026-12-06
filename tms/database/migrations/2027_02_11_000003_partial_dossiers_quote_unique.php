<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * One live dossier per quote: a dossier in the trash no longer blocks a new
 * one (administrator's trash, spec 2026-12-06 § 8). Restoring the old one is
 * then refused by Sessions\Trash\SessionsRestorer.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('alter table dossiers drop constraint if exists dossiers_quote_id_unique');
        DB::statement('drop index if exists dossiers_quote_id_unique');
        DB::statement('create unique index dossiers_quote_id_unique on dossiers (quote_id) where deleted_at is null');
    }

    public function down(): void
    {
        DB::statement('drop index if exists dossiers_quote_id_unique');
        DB::statement('alter table dossiers add constraint dossiers_quote_id_unique unique (quote_id)');
    }
};
