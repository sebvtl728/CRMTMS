<?php

use App\Modules\Core\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The partner logos of a company (Région, FSE, OPCO…), printed on the
     * contracts and conventions it issues: the administrator names each
     * image and marks the ones offered by default; the choice is made at
     * each issue (Core\Companies\PartnerLogos). The image lives on the
     * private disk (tenants/<tenant>/companies/<company>/partners/).
     */
    public function up(): void
    {
        Schema::create('company_partner_logos', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->index()->constrained('tenants')->cascadeOnDelete();
            $table->foreignUuid('company_id')->constrained('companies')->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('path', 255);
            $table->boolean('is_default')->default(false);
            $table->timestampsTz();

            $table->index(['company_id', 'created_at']);
        });
        Rls::enable('company_partner_logos');
    }

    public function down(): void
    {
        Schema::dropIfExists('company_partner_logos');
    }
};
