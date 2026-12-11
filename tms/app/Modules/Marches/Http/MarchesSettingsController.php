<?php

namespace App\Modules\Marches\Http;

use App\Http\Controllers\Controller;
use App\Modules\Core\Audit\AuditRecorder;
use App\Modules\Core\Tenancy\Tenant;
use App\Modules\Core\Tenancy\TenantContext;
use App\Modules\Marches\MarchesSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** Administration › Marchés publics: the notice before an end (settings.manage). */
final class MarchesSettingsController extends Controller
{
    public function __construct(private readonly TenantContext $tenants, private readonly AuditRecorder $audit) {}

    public function edit(Request $request): Response
    {
        return Inertia::render('admin/marches-settings', [
            'settings' => ['ending_notice_days' => MarchesSettings::endingNoticeDays()],
            'status' => $request->session()->get('status'),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $message = 'Le préavis est un nombre de jours de 1 à 365.';
        $days = (int) $request->validate(
            ['ending_notice_days' => ['required', 'integer', 'between:1,'.MarchesSettings::MAX_NOTICE]],
            ['ending_notice_days.required' => $message, 'ending_notice_days.integer' => $message, 'ending_notice_days.between' => $message],
        )['ending_notice_days'];

        DB::transaction(function () use ($days): void {
            // Row lock: two administrators saving at once do not overwrite each other's settings.
            $tenant = Tenant::query()->lockForUpdate()->findOrFail($this->tenants->id());
            $old = MarchesSettings::endingNoticeDays();
            if ($old === $days) {
                return;
            }
            MarchesSettings::setEndingNoticeDays($days);
            $this->audit->record('marches.settings.updated', $tenant, ['ending_notice_days' => $old], ['ending_notice_days' => $days]);
        });

        return to_route('admin.marches-settings.edit')->with('status', 'Réglages des marchés publics enregistrés.');
    }
}
