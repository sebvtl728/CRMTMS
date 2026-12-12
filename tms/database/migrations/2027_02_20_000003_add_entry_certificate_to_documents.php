<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Marchés M5: the « Attestation d'entrée en formation », a per-trainee document. */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE documents DROP CONSTRAINT documents_type_check');
        DB::statement("ALTER TABLE documents ADD CONSTRAINT documents_type_check CHECK (type IN ('convention', 'contract', 'convocation', 'completion_certificate', 'realisation_certificate', 'apprenticeship_convention', 'professionalisation_convention', 'individual_contract', 'internal_rules', 'image_rights', 'entry_certificate'))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE documents DROP CONSTRAINT documents_type_check');
        DB::statement("ALTER TABLE documents ADD CONSTRAINT documents_type_check CHECK (type IN ('convention', 'contract', 'convocation', 'completion_certificate', 'realisation_certificate', 'apprenticeship_convention', 'professionalisation_convention', 'individual_contract', 'internal_rules', 'image_rights'))");
    }
};
