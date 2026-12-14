<?php

use App\Modules\Core\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * History of the registrations to information meetings: one row per
 * (meeting, candidature), kept when an absent candidate is moved to another
 * meeting (moved_to_meeting_id) so the first meeting keeps its figures.
 * candidatures.info_meeting_id stays the current meeting.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('info_meeting_registrations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->foreignUuid('info_meeting_id')->constrained('info_meetings')->cascadeOnDelete();
            $table->foreignUuid('candidature_id')->constrained('candidatures')->cascadeOnDelete();
            $table->string('attendance', 10)->nullable();
            $table->timestampTz('reminded_at')->nullable();
            $table->string('reminder_status', 10)->nullable();
            $table->foreignUuid('moved_to_meeting_id')->nullable()->constrained('info_meetings')->nullOnDelete();
            $table->timestampTz('moved_at')->nullable();
            $table->timestampsTz();
            $table->unique(['info_meeting_id', 'candidature_id']);
            $table->index('candidature_id');
        });
        Rls::enable('info_meeting_registrations');

        // The current registrations, organisme by organisme (row level security).
        $previous = DB::selectOne("select current_setting('app.tenant_id', true) as v")->v ?? '';
        foreach (DB::table('tenants')->pluck('id') as $tenantId) {
            DB::statement("select set_config('app.tenant_id', ?, true)", [$tenantId]);
            $now = now();
            DB::table('candidatures')->whereNotNull('info_meeting_id')->orderBy('id')
                ->select(['id', 'info_meeting_id', 'info_meeting_attendance'])
                ->chunk(500, function ($rows) use ($tenantId, $now): void {
                    DB::table('info_meeting_registrations')->insert($rows->map(fn ($c) => [
                        'id' => (string) Str::uuid7(), 'tenant_id' => $tenantId, 'info_meeting_id' => $c->info_meeting_id,
                        'candidature_id' => $c->id, 'attendance' => $c->info_meeting_attendance, 'created_at' => $now, 'updated_at' => $now,
                    ])->all());
                });
        }
        DB::statement("select set_config('app.tenant_id', ?, true)", [$previous]);
    }

    public function down(): void
    {
        Schema::dropIfExists('info_meeting_registrations');
    }
};
