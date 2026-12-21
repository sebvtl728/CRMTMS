<?php

use App\Modules\Core\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Telephonie: which user of the phone system each account is. */
    public function up(): void
    {
        Schema::create('phone_extensions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('phone_user_id', 255);
            $table->string('phone_name', 300);
            $table->timestampsTz();
            $table->unique(['tenant_id', 'user_id']);
            $table->unique(['tenant_id', 'phone_user_id']);
        });
        Rls::enable('phone_extensions');
    }

    public function down(): void
    {
        Schema::dropIfExists('phone_extensions');
    }
};
