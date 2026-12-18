<?php

use App\Modules\Core\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The establishments of a company (one SIRET per site, e.g. Saint-Herblain
     * and Mayenne): the issuer of an invoice sent to an OPCO is the
     * establishment that trains the apprentice (Core\Companies\CompanyEstablishments).
     * The company's own SIRET stays the head office.
     */
    public function up(): void
    {
        Schema::create('company_establishments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->index()->constrained('tenants')->cascadeOnDelete();
            $table->foreignUuid('company_id')->constrained('companies')->cascadeOnDelete();
            $table->string('label', 120);
            $table->char('siret', 14);
            $table->string('address_line1', 255)->nullable();
            $table->string('address_postal_code', 10)->nullable();
            $table->string('address_city', 120)->nullable();
            $table->string('uai', 8)->nullable();
            $table->timestampsTz();

            $table->unique(['tenant_id', 'siret']);
            $table->index(['company_id', 'label']);
        });
        Rls::enable('company_establishments');
    }

    public function down(): void
    {
        Schema::dropIfExists('company_establishments');
    }
};
