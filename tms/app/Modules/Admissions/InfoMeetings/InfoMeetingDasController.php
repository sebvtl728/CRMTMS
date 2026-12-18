<?php

namespace App\Modules\Admissions\InfoMeetings;

use App\Http\Controllers\Controller;
use App\Modules\Admissions\AdmissionsVisibility;
use App\Modules\Admissions\Candidatures\CandidatureController;
use App\Modules\Admissions\Permissions;
use App\Modules\Core\References\ReferenceItem;
use App\Modules\Core\References\ReferenceList;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Switches the information meetings of one DAS on or off. */
class InfoMeetingDasController extends Controller
{
    public function update(Request $request, string $das): RedirectResponse
    {
        $user = CandidatureController::user($request);
        $item = ReferenceItem::query()->where('list', ReferenceList::Das)->whereKey($das)->first();
        abort_if($item === null, 404);
        abort_unless(AdmissionsVisibility::allowsDas($user, Permissions::INFO_MEETINGS_ACTIVATE, $item->id), 403);
        $enabled = $request->validate(['enabled' => ['required', 'boolean']])['enabled'];
        $enabled = filter_var($enabled, FILTER_VALIDATE_BOOLEAN);

        InfoMeetingDas::set($item, $enabled, $user);

        return back()->with('status', ($enabled ? 'Infos collectives activées' : 'Infos collectives désactivées').' pour le DAS '.$item->label.'.');
    }
}
