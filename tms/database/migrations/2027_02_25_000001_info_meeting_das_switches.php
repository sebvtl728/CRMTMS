<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Information meetings switched on per DAS: every DAS that exists today is
 * switched on (nothing changes for anyone), a DAS created later starts off
 * (tenants.settings.admissions.info_meeting_das, read by InfoMeetingDas).
 * Run per tenant (FORCE RLS on reference_items); a list already set stays.
 */
return new class extends Migration
{
    public function up(): void
    {
        $previous = DB::selectOne("select current_setting('app.tenant_id', true) as v")->v ?? '';

        foreach (DB::table('tenants')->get(['id', 'settings']) as $tenant) {
            DB::statement("select set_config('app.tenant_id', ?, true)", [$tenant->id]);
            $settings = json_decode((string) ($tenant->settings ?? '{}'), true) ?: [];
            if (is_array($settings['admissions']['info_meeting_das'] ?? null)) {
                continue;
            }
            $settings['admissions']['info_meeting_das'] = DB::table('reference_items')
                ->where('tenant_id', $tenant->id)->where('list', 'das')
                ->pluck('id')->map(fn ($id) => (string) $id)->values()->all();
            DB::table('tenants')->where('id', $tenant->id)->update(['settings' => json_encode($settings)]);
        }

        DB::statement("select set_config('app.tenant_id', ?, true)", [$previous]);
    }

    public function down(): void
    {
        foreach (DB::table('tenants')->get(['id', 'settings']) as $tenant) {
            $settings = json_decode((string) ($tenant->settings ?? '{}'), true) ?: [];
            unset($settings['admissions']['info_meeting_das']);
            DB::table('tenants')->where('id', $tenant->id)->update(['settings' => json_encode($settings)]);
        }
    }
};
