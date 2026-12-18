<?php

namespace App\Modules\Admissions\InfoMeetings;

use App\Http\Controllers\Controller;
use App\Modules\Admissions\Candidatures\CandidatureController;
use App\Modules\Admissions\Permissions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Opens and closes the public link of a meeting (rights to change the
 * candidatures, within the scope).
 */
class InfoMeetingLinkController extends Controller
{
    public function store(Request $request, InfoMeeting $infoMeeting, InfoMeetingLink $link): JsonResponse
    {
        InfoMeetingController::authorizeOn($request, Permissions::INFO_MEETINGS_MANAGE, $infoMeeting);
        $url = InfoMeetingLink::url($link->open($infoMeeting, CandidatureController::user($request)));

        return response()->json(['url' => $url, 'svg' => InfoMeetingQr::svg($url)]);
    }

    public function destroy(Request $request, InfoMeeting $infoMeeting, InfoMeetingLink $link): JsonResponse
    {
        InfoMeetingController::authorizeOn($request, Permissions::INFO_MEETINGS_MANAGE, $infoMeeting);
        $link->close($infoMeeting);

        return response()->json(['url' => null]);
    }
}
