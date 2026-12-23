<?php

use App\Modules\Core\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * CRM › Partenaires (spec 2026-12-23 § 5.2, § 5.3): the trainings sold with a
 * partner (subcontractor or reseller) and each sale, carrying the sale price,
 * the partner's share (amount or rate) and the fees on the same line. Amounts
 * in cents, rates in basis points; the sale copies the offer's values.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('partner_offers', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->index()->constrained('tenants')->cascadeOnDelete();
            $table->foreignUuid('organisation_id')->index()->constrained('organisations');
            $table->string('direction', 15);
            $table->string('invoiced_by', 10)->default('us');
            $table->string('label', 200);
            $table->uuid('training_id')->nullable()->index();
            $table->foreignUuid('das_id')->nullable()->constrained('reference_items');
            $table->foreignUuid('unit_id')->constrained('reference_items');
            $table->bigInteger('unit_price_cents');
            $table->string('share_mode', 10);
            $table->bigInteger('share_amount_cents')->nullable();
            $table->integer('share_rate_bp')->nullable();
            $table->text('notes')->nullable();
            $table->timestampTz('archived_at')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->softDeletesTz();
        });
        $this->checks('partner_offers');
        Rls::enable('partner_offers');

        Schema::create('partner_sales', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignUuid('partner_offer_id')->index()->constrained('partner_offers');
            $table->string('direction', 15);
            $table->string('invoiced_by', 10)->default('us');
            $table->foreignUuid('organisation_id')->nullable()->index()->constrained('organisations');
            $table->foreignUuid('person_id')->nullable()->index()->constrained('people');
            $table->foreignUuid('quote_id')->nullable()->index()->constrained('quotes');
            $table->date('performed_on');
            $table->foreignUuid('responsible_user_id')->nullable()->index()->constrained('users')->nullOnDelete();
            $table->foreignUuid('das_id')->nullable()->constrained('reference_items');
            $table->decimal('quantity', 10, 2);
            $table->bigInteger('unit_price_cents');
            $table->string('share_mode', 10);
            $table->bigInteger('share_amount_cents')->nullable();
            $table->integer('share_rate_bp')->nullable();
            $table->bigInteger('fees_cents')->default(0);
            $table->bigInteger('actual_share_cents')->nullable();
            $table->string('actual_reference', 100)->nullable();
            $table->text('notes')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->softDeletesTz();
            $table->index(['tenant_id', 'performed_on']);
        });
        $this->checks('partner_sales');
        DB::statement('alter table partner_sales add constraint partner_sales_client_check check (organisation_id is null or person_id is null)');
        DB::statement('alter table partner_sales add constraint partner_sales_quantity_check check (quantity > 0)');
        DB::statement('alter table partner_sales add constraint partner_sales_amounts_check check (fees_cents >= 0 and (actual_share_cents is null or actual_share_cents >= 0))');
        Rls::enable('partner_sales');
    }

    public function down(): void
    {
        Schema::dropIfExists('partner_sales');
        Schema::dropIfExists('partner_offers');
    }

    private function checks(string $table): void
    {
        DB::statement("alter table {$table} add constraint {$table}_direction_check check (direction in ('subcontracting', 'resale'))");
        DB::statement("alter table {$table} add constraint {$table}_invoiced_by_check check (invoiced_by in ('us', 'partner') and (direction = 'resale' or invoiced_by = 'us'))");
        DB::statement("alter table {$table} add constraint {$table}_share_check check ((share_mode = 'amount' and share_amount_cents is not null and share_amount_cents >= 0 and share_rate_bp is null) or (share_mode = 'percent' and share_rate_bp between 0 and 10000 and share_amount_cents is null))");
        DB::statement("alter table {$table} add constraint {$table}_price_check check (unit_price_cents >= 0)");
    }
};
