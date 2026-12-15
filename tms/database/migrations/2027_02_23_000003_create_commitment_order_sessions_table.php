<?php

use App\Modules\Core\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Marchés, forfait par session (spec 2026-12-15 § 4.2, § 4.3): an order of
 * a « session » lot covers several sessions (one order per session at
 * most, whatever its kind) and the number of sessions it orders; every
 * order may name the organisation invoiced in place of the buyer.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('commitment_order_sessions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->index()->constrained('tenants')->cascadeOnDelete();
            $table->foreignUuid('order_id')->constrained('commitment_orders')->cascadeOnDelete();
            $table->foreignUuid('training_session_id')->constrained('training_sessions')->cascadeOnDelete();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->unique('training_session_id');
            $table->index('order_id');
        });
        Rls::enable('commitment_order_sessions');

        Schema::table('commitment_orders', function (Blueprint $table) {
            $table->integer('sessions')->nullable();
            $table->foreignUuid('bill_to_organisation_id')->nullable()->constrained('organisations')->nullOnDelete();
        });
        DB::statement('alter table commitment_orders add constraint commitment_orders_sessions_check check (sessions is null or sessions >= 0)');
    }

    public function down(): void
    {
        DB::statement('alter table commitment_orders drop constraint if exists commitment_orders_sessions_check');
        Schema::table('commitment_orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('bill_to_organisation_id');
            $table->dropColumn('sessions');
        });
        Schema::dropIfExists('commitment_order_sessions');
    }
};
