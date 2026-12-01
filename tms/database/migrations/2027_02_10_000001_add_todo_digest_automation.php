<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** The morning digest of « À traiter » by e-mail, once per user and day (alerts of the managers, 2026-12-01). */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE automation_sends DROP CONSTRAINT automation_sends_kind_check');
        DB::statement("ALTER TABLE automation_sends ADD CONSTRAINT automation_sends_kind_check CHECK (kind IN ('convocation', 'day_before', 'signature_reminder', 'certificate', 'convention', 'booklet', 'booklet_reminder', 'placement_booklet', 'placement_booklet_reminder', 'todo_digest'))");
    }

    public function down(): void
    {
        DB::statement("DELETE FROM automation_sends WHERE kind = 'todo_digest'");
        DB::statement('ALTER TABLE automation_sends DROP CONSTRAINT automation_sends_kind_check');
        DB::statement("ALTER TABLE automation_sends ADD CONSTRAINT automation_sends_kind_check CHECK (kind IN ('convocation', 'day_before', 'signature_reminder', 'certificate', 'convention', 'booklet', 'booklet_reminder', 'placement_booklet', 'placement_booklet_reminder'))");
    }
};
