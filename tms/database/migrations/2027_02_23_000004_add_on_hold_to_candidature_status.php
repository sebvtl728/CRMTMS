<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** « En attente »: a decision put off after the interview (CandidatureStatus::OnHold). */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('alter table candidatures drop constraint candidatures_status_check');
        DB::statement("alter table candidatures add constraint candidatures_status_check check (status in ('identified', 'positioning_sent', 'positioning_received', 'interview', 'on_hold', 'admitted', 'rejected', 'withdrawn'))");
    }

    public function down(): void
    {
        DB::statement("update candidatures set status = 'interview' where status = 'on_hold'");
        DB::statement('alter table candidatures drop constraint candidatures_status_check');
        DB::statement("alter table candidatures add constraint candidatures_status_check check (status in ('identified', 'positioning_sent', 'positioning_received', 'interview', 'admitted', 'rejected', 'withdrawn'))");
    }
};
