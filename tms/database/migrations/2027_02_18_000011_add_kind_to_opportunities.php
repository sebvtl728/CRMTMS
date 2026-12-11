<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Kind of an opportunity (Marchés M3): « standard » for every existing one;
 * other kinds (« tender ») are declared by modules (Crm\Public\OpportunityKinds)
 * and carry their own stage list.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('opportunities', function (Blueprint $table): void {
            $table->string('kind', 30)->default('standard')->after('title');
            $table->index(['tenant_id', 'kind']);
        });
    }

    public function down(): void
    {
        Schema::table('opportunities', function (Blueprint $table): void {
            $table->dropIndex(['tenant_id', 'kind']);
            $table->dropColumn('kind');
        });
    }
};
