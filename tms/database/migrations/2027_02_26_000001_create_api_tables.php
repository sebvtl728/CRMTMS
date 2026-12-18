<?php

use App\Modules\Core\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * External API: the access keys (one per connected tool, sha256 of the
     * secret only, functions ticked for the key, optional prescriber
     * organisation) and the call log (no body, no query, no personal data;
     * the IP is kept as an HMAC).
     */
    public function up(): void
    {
        Schema::create('api_keys', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->index()->constrained('tenants')->cascadeOnDelete();
            $table->string('name', 100);
            $table->string('prefix', 8)->unique();
            $table->string('secret_hash', 64);
            $table->jsonb('functions')->default('[]');
            $table->foreignUuid('prescriber_organisation_id')->nullable()->constrained('organisations')->nullOnDelete();
            $table->timestampTz('last_used_at')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('revoked_at')->nullable();
            $table->foreignUuid('revoked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
        });
        DB::statement('create unique index api_keys_active_name_unique on api_keys (tenant_id, name) where revoked_at is null');
        Rls::enable('api_keys');

        Schema::create('api_calls', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignUuid('api_key_id')->nullable()->constrained('api_keys')->nullOnDelete();
            $table->string('function', 40)->nullable();
            $table->string('method', 8);
            $table->string('path_pattern', 120);
            $table->smallInteger('status');
            $table->integer('duration_ms');
            $table->integer('items')->default(0);
            $table->string('ip_hash', 64);
            $table->timestampTz('created_at')->useCurrent();
            $table->index(['tenant_id', 'created_at']);
            $table->index(['api_key_id', 'created_at']);
        });
        Rls::enable('api_calls');
    }

    public function down(): void
    {
        Schema::dropIfExists('api_calls');
        Schema::dropIfExists('api_keys');
    }
};
