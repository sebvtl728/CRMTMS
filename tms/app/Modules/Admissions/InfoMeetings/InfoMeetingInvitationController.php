<?php

namespace App\Modules\Admissions\InfoMeetings;

use App\Http\Controllers\Controller;
use App\Modules\Admissions\Candidatures\Candidature;
use App\Modules\Admissions\Permissions;
use App\Modules\Core\Companies\Brand;
use App\Modules\Core\Companies\CompanyBranding;
use App\Modules\Core\Documents\PdfRenderer;
use App\Modules\Crm\Public\Fiches;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

/**
 * « Faire remplir sa fiche » from the « Inscrits » of a meeting: the
 * personal link as a QR code, by e-mail (one or all), on the printed
 * convocations. Rights of the meeting (update); 404 for a candidature that
 * is not registered to it.
 */
class InfoMeetingInvitationController extends Controller
{
    public function show(Request $request, InfoMeeting $infoMeeting, string $candidatureId, InfoMeetingInvitations $invitations): JsonResponse
    {
        $candidature = self::registered($request, $infoMeeting, $candidatureId);
        ['invitation' => $invitation, 'token' => $token] = $invitations->link($infoMeeting, $candidature);
        $url = InfoMeetingInvitations::url($token);

        return response()->json([
            'url' => $url,
            'svg' => InfoMeetingQr::svg($url),
            'expires_on' => $invitation->expires_at->setTimezone('Europe/Paris')->format('Y-m-d'),
        ]);
    }

    public function email(Request $request, InfoMeeting $infoMeeting, string $candidatureId, InfoMeetingInvitations $invitations): RedirectResponse
    {
        $invitations->email($infoMeeting, self::registered($request, $infoMeeting, $candidatureId));

        return back()->with('status', 'Lien de la fiche envoyé par e-mail.');
    }

    public function emailAll(Request $request, InfoMeeting $infoMeeting, InfoMeetingInvitations $invitations): RedirectResponse
    {
        self::authorize($request, $infoMeeting);
        ['sent' => $sent, 'without_email' => $without] = $invitations->emailAll($infoMeeting);
        $message = "{$sent} e-mail(s) envoyé(s).";
        if ($without > 0) {
            $message .= ' '.($without === 1 ? '1 candidat sans adresse e-mail' : "{$without} candidats sans adresse e-mail").' : imprimez sa convocation ou montrez son QR code.';
        }

        return back()->with('status', $message);
    }

    /** One page per registered candidate whose record is not sent: the meeting and the personal QR code. */
    public function convocations(Request $request, InfoMeeting $infoMeeting, InfoMeetingInvitations $invitations, PdfRenderer $renderer, CompanyBranding $branding): Response
    {
        self::authorize($request, $infoMeeting);
        $pending = $invitations->pending($infoMeeting);
        $names = app(Fiches::class)->personLabels(array_map(fn (Candidature $c) => $c->person_id, $pending));
        $pages = [];
        foreach ($pending as $candidature) {
            ['invitation' => $invitation, 'token' => $token] = $invitations->link($infoMeeting, $candidature);
            $url = InfoMeetingInvitations::url($token);
            $pages[] = [
                'name' => $names[$candidature->person_id]['label'] ?? '—',
                'url' => $url,
                'svg' => InfoMeetingQr::svg($url),
                'expires_on' => $invitation->expires_at->setTimezone('Europe/Paris')->format('d/m/Y'),
            ];
        }
        $company = Brand::company();
        $start = $infoMeeting->starts_at->setTimezone('Europe/Paris');
        $pdf = $renderer->fromHtml(view('documents.info-meeting-convocations', [
            'company' => ['name' => $company->name ?? '', 'logo' => $company === null ? null : $branding->logoDataUri($company)],
            'meeting' => [
                'title' => $infoMeeting->title,
                'day' => $start->format('d/m/Y'),
                'starts' => $start->format('H:i'),
                'ends' => $infoMeeting->ends_at->setTimezone('Europe/Paris')->format('H:i'),
                'location' => $infoMeeting->location,
            ],
            'pages' => $pages,
        ])->render());

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="convocations-'.Str::slug($infoMeeting->title).'.pdf"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private static function authorize(Request $request, InfoMeeting $meeting): void
    {
        InfoMeetingController::authorizeOn($request, Permissions::INFO_MEETINGS_MANAGE, $meeting);
        abort_if($meeting->trashed(), 404);
    }

    private static function registered(Request $request, InfoMeeting $meeting, string $candidatureId): Candidature
    {
        self::authorize($request, $meeting);
        abort_unless(Str::isUuid($candidatureId), 404);

        return Candidature::query()->where('info_meeting_id', $meeting->id)->findOrFail($candidatureId);
    }
}
