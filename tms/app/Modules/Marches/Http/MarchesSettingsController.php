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

/** Administration › Marchés publics: the notices before an end and before a tender deadline (marches.settings). */
final class MarchesSettingsController extends Controller
{
    public function __construct(private readonly TenantContext $tenants, private readonly AuditRecorder $audit) {}

    public function edit(Request $request): Response
    {
        return Inertia::render('admin/marches-settings', [
            'settings' => ['ending_notice_days' => MarchesSettings::endingNoticeDays(), 'tender_notice_days' => MarchesSettings::tenderNoticeDays()],
            'status' => $request->session()->get('status'),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $message = 'Le préavis est un nombre de jours de 1 à 365.';
        $tenderMessage = 'Le préavis des appels d\'offres est un nombre de jours de 1 à 60.';
        $values = $request->validate([
            'ending_notice_days' => ['required', 'integer', 'between:1,'.MarchesSettings::MAX_NOTICE],
            'tender_notice_days' => ['sometimes', 'required', 'integer', 'between:1,'.MarchesSettings::MAX_TENDER_NOTICE],
        ], [
            'ending_notice_days.required' => $message, 'ending_notice_days.integer' => $message, 'ending_notice_days.between' => $message,
            'tender_notice_days.required' => $tenderMessage, 'tender_notice_days.integer' => $tenderMessage, 'tender_notice_days.between' => $tenderMessage,
        ]);
        $days = (int) $values['ending_notice_days'];
        $tenderDays = isset($values['tender_notice_days']) ? (int) $values['tender_notice_days'] : null;

        DB::transaction(function () use ($days, $tenderDays): void {
            // Row lock: two administrators saving at once do not overwrite each other's settings.
            $tenant = Tenant::query()->lockForUpdate()->findOrFail($this->tenants->id());
            $old = ['ending_notice_days' => MarchesSettings::endingNoticeDays(), 'tender_notice_days' => MarchesSettings::tenderNoticeDays()];
            $new = ['ending_notice_days' => $days, 'tender_notice_days' => $tenderDays ?? $old['tender_notice_days']];
            if ($old === $new) {
                return;
            }
            MarchesSettings::setEndingNoticeDays($new['ending_notice_days']);
            MarchesSettings::setTenderNoticeDays($new['tender_notice_days']);
            $this->audit->record('marches.settings.updated', $tenant, $old, $new);
        });

        return to_route('admin.marches-settings.edit')->with('status', 'Réglages des marchés publics enregistrés.');
    }
}
