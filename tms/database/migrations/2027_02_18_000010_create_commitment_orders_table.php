<?php

use App\Modules\Core\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Marchés publics (M2, spec 2026-12-10-marches-m2-bons-de-commande § 4):
 * purchase orders of a lot, one per session at most. The session foreign
 * key is a constraint only: Marches reads sessions through their public
 * services.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('commitment_orders', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->index()->constrained('tenants')->cascadeOnDelete();
            $table->foreignUuid('commitment_id')->constrained('public_commitments')->cascadeOnDelete();
            $table->foreignUuid('lot_id')->constrained('commitment_lots');
            $table->string('number', 50);
            $table->date('ordered_on');
            $table->foreignUuid('training_session_id')->nullable()->constrained('training_sessions')->nullOnDelete();
            $table->integer('places')->nullable();
            $table->decimal('hours', 8, 2)->nullable();
            $table->decimal('amount', 12, 2)->nullable();
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->text('notes')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->softDeletesTz();
            $table->index('lot_id');
        });
        DB::statement('alter table commitment_orders add constraint commitment_orders_values_check check ((places is null or places >= 0) and (hours is null or hours >= 0) and (amount is null or amount >= 0))');
        DB::statement('alter table commitment_orders add constraint commitment_orders_dates_check check (starts_on is null or ends_on is null or ends_on >= starts_on)');
        DB::statement('create unique index commitment_orders_number_unique on commitment_orders (commitment_id, number) where deleted_at is null');
        DB::statement('create unique index commitment_orders_session_unique on commitment_orders (training_session_id) where deleted_at is null and training_session_id is not null');
        Rls::enable('commitment_orders');
    }

    public function down(): void
    {
        Schema::dropIfExists('commitment_orders');
    }
};
