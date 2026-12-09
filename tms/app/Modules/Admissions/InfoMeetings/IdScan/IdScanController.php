<?php

namespace App\Modules\Admissions\InfoMeetings\IdScan;

use App\Http\Controllers\Controller;
use App\Modules\Admissions\InfoMeetings\InfoMeeting;
use App\Modules\Admissions\InfoMeetings\InfoMeetingQr;
use App\Modules\Core\Users\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** « Scanner une pièce d'identité » in « Ajouter une personne »: the QR code, then the screen asks every 2 s. */
class IdScanController extends Controller
{
    public function store(Request $request, InfoMeeting $infoMeeting, IdScans $scans): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $token = $scans->start($infoMeeting, $user);
        $url = route('id-scan.public.show', $token);
        // A screen opened on « localhost » would give the phone an address it cannot reach.
        if (in_array($request->getHost(), ['localhost', '127.0.0.1', '[::1]', '::1'], true)) {
            $url = rtrim((string) config('app.url'), '/').route('id-scan.public.show', $token, false);
        }

        return response()->json(['token' => $token, 'url' => $url, 'svg' => InfoMeetingQr::svg($url)]);
    }

    public function show(Request $request, InfoMeeting $infoMeeting, string $token, IdScans $scans): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $fields = $scans->take($token, $infoMeeting, $user);
        abort_if($fields === false, 404);

        return response()->json($fields === null ? ['status' => 'waiting'] : ['status' => 'read', 'fields' => $fields]);
    }

    public function destroy(Request $request, InfoMeeting $infoMeeting, string $token, IdScans $scans): Response
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($scans->cancel($token, $infoMeeting, $user), 404);

        return response()->noContent();
    }
}
