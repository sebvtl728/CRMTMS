<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * « Zéro papier » of the apprenticeship booklet (plan 2026-11-30, task 8):
 * the legal representative of a minor apprentice signs the company page of
 * the month by his own link (signer « legal », after the apprentice, before
 * the tutor), and a company visit is signed on site, on the trainer's
 * screen, by the tutor and the apprentice. The legal representative is not
 * a person of the CRM: his links carry the apprentice's person_id.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('follow_up_pages', function (Blueprint $table) {
            $table->timestampTz('legal_signed_at')->nullable();
            $table->string('legal_signature_path')->nullable();
            $table->string('legal_signer_name')->nullable();
            $table->boolean('legal_paper')->default(false);
            $table->string('legal_ip', 45)->nullable();
            $table->string('legal_agent', 500)->nullable();
            $table->uuid('legal_link_id')->nullable();
        });
        DB::statement('alter table follow_up_links drop constraint follow_up_links_signer_check');
        DB::statement("alter table follow_up_links add constraint follow_up_links_signer_check check (signer in ('trainee', 'tutor', 'legal'))");

        Schema::table('follow_up_visits', function (Blueprint $table) {
            $table->uuid('tutor_person_id')->nullable();
            foreach (['tutor', 'trainee'] as $signer) {
                $table->timestampTz($signer.'_signed_at')->nullable();
                $table->string($signer.'_signature_path')->nullable();
                $table->string($signer.'_signer_name')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('follow_up_visits', function (Blueprint $table) {
            $table->dropColumn(['tutor_person_id', 'tutor_signed_at', 'tutor_signature_path', 'tutor_signer_name', 'trainee_signed_at', 'trainee_signature_path', 'trainee_signer_name']);
        });
        DB::statement('delete from follow_up_links where signer = \'legal\'');
        DB::statement('alter table follow_up_links drop constraint follow_up_links_signer_check');
        DB::statement("alter table follow_up_links add constraint follow_up_links_signer_check check (signer in ('trainee', 'tutor'))");
        Schema::table('follow_up_pages', function (Blueprint $table) {
            $table->dropColumn(['legal_signed_at', 'legal_signature_path', 'legal_signer_name', 'legal_paper', 'legal_ip', 'legal_agent', 'legal_link_id']);
        });
    }
};
