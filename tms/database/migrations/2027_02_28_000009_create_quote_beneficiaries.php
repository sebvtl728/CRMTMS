<?php

use App\Modules\Core\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The people trained under a quote (« Bénéficiaires », printed below its
     * subject): neither its account nor its recipient.
     */
    public function up(): void
    {
        Schema::create('quote_beneficiaries', function (Blueprint $table) {
            $table->foreignUuid('tenant_id')->index()->constrained('tenants')->cascadeOnDelete();
            $table->foreignUuid('quote_id')->constrained('quotes')->cascadeOnDelete();
            $table->foreignUuid('person_id')->constrained('people')->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->primary(['quote_id', 'person_id']);
            $table->index('person_id');
        });

        Rls::enable('quote_beneficiaries');
    }

    public function down(): void
    {
        Schema::dropIfExists('quote_beneficiaries');
    }
};
