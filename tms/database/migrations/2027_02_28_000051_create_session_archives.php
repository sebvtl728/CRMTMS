<?php

use App\Modules\Core\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Archives of a session asked for on its page: a ZIP kept a few days, for who asked for it. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('session_archives', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->index()->constrained('tenants')->cascadeOnDelete();
            $table->foreignUuid('training_session_id')->index()->constrained('training_sessions')->cascadeOnDelete();
            $table->foreignUuid('requested_by')->constrained('users')->cascadeOnDelete();
            $table->string('status', 10)->default('pending');
            $table->boolean('with_proofs')->default(false);
            $table->string('path')->nullable();
            $table->string('sha256', 64)->nullable();
            $table->unsignedBigInteger('size')->nullable();
            $table->timestampTz('expires_at');
            $table->timestamps();
        });
        DB::statement("alter table session_archives add constraint session_archives_status_check check (status in ('pending', 'ready', 'failed'))");
        DB::statement("alter table session_archives add constraint session_archives_ready_check check (status <> 'ready' or (path is not null and sha256 is not null))");
        Rls::enable('session_archives');
    }

    public function down(): void
    {
        Schema::dropIfExists('session_archives');
    }
};
