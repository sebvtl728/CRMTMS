<?php

use App\Modules\Core\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Marchés publics (M1, spec 2026-12-10-marches-m1-socle-design § 4): public
 * commitments (market, framework agreement, convention, individual aid),
 * their lots and the trainings of each lot, and the links of a session and
 * of a funding to a lot. The foreign keys to Sessions and the Catalogue are
 * constraints only: Marches reads them through their public services.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('public_commitments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->index()->constrained('tenants')->cascadeOnDelete();
            $table->foreignUuid('type_id')->constrained('reference_items');
            $table->foreignUuid('buyer_organisation_id')->constrained('organisations');
            $table->string('reference', 100)->nullable();
            $table->string('title', 200);
            $table->foreignUuid('das_id')->nullable()->constrained('reference_items');
            $table->date('starts_on');
            $table->date('ends_on');
            $table->decimal('max_amount', 12, 2)->nullable();
            $table->foreignUuid('billing_mode_id')->nullable()->constrained('reference_items');
            $table->foreignUuid('responsible_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->softDeletesTz();
            $table->index(['tenant_id', 'buyer_organisation_id']);
        });
        DB::statement('alter table public_commitments add constraint public_commitments_dates_check check (ends_on >= starts_on)');
        DB::statement('alter table public_commitments add constraint public_commitments_amount_check check (max_amount is null or max_amount >= 0)');
        DB::statement('create unique index public_commitments_reference_unique on public_commitments (tenant_id, buyer_organisation_id, reference) where deleted_at is null and reference is not null');
        Rls::enable('public_commitments');

        Schema::create('commitment_lots', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->index()->constrained('tenants')->cascadeOnDelete();
            $table->foreignUuid('commitment_id')->constrained('public_commitments')->cascadeOnDelete();
            $table->string('number', 20);
            $table->string('title', 200);
            $table->integer('places')->nullable();
            $table->decimal('unit_price', 12, 2)->nullable();
            $table->foreignUuid('pricing_unit_id')->nullable()->constrained('reference_items');
            $table->decimal('hours', 8, 2)->nullable();
            $table->smallInteger('position')->default(1);
            $table->timestampsTz();
            $table->softDeletesTz();
        });
        DB::statement('alter table commitment_lots add constraint commitment_lots_values_check check ((places is null or places >= 0) and (unit_price is null or unit_price >= 0) and (hours is null or hours >= 0))');
        DB::statement('create unique index commitment_lots_number_unique on commitment_lots (commitment_id, number) where deleted_at is null');
        Rls::enable('commitment_lots');

        Schema::create('commitment_lot_trainings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->index()->constrained('tenants')->cascadeOnDelete();
            $table->foreignUuid('lot_id')->constrained('commitment_lots')->cascadeOnDelete();
            $table->foreignUuid('training_id')->constrained('trainings');
            $table->timestampsTz();
            $table->unique(['lot_id', 'training_id']);
            $table->index('training_id');
        });
        Rls::enable('commitment_lot_trainings');

        Schema::create('commitment_session_links', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->index()->constrained('tenants')->cascadeOnDelete();
            $table->foreignUuid('lot_id')->constrained('commitment_lots');
            $table->foreignUuid('training_session_id')->unique()->constrained('training_sessions')->cascadeOnDelete();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->index('lot_id');
        });
        Rls::enable('commitment_session_links');

        Schema::create('commitment_funding_links', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->index()->constrained('tenants')->cascadeOnDelete();
            $table->foreignUuid('lot_id')->constrained('commitment_lots');
            $table->foreignUuid('funding_id')->unique()->constrained('fundings')->cascadeOnDelete();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->index('lot_id');
        });
        Rls::enable('commitment_funding_links');
    }

    public function down(): void
    {
        foreach (['commitment_funding_links', 'commitment_session_links', 'commitment_lot_trainings', 'commitment_lots', 'public_commitments'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
