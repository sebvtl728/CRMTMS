<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The version of the canonical content an invoice was hashed with
     * (Finance\Integrity). 1: the pieces validated so far, untouched (adding
     * a column fires no update trigger); 2: set at validation from now on,
     * the market label of a dossier invoice chained too.
     */
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->smallInteger('integrity_version')->default(1);
        });
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropColumn('integrity_version');
        });
    }
};
