<?php

namespace App\Modules\Admissions\InfoMeetings;

use App\Http\Controllers\Controller;
use App\Modules\Core\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * The public form of an information meeting (no account; the host gives the
 * organisme). Every unusable link answers the same « lien invalide » page
 * (404). The page shows the title, the day and the trainings only.
 */
class PublicInfoMeetingController extends Controller
{
    public function show(Request $request, string $token): SymfonyResponse
    {
        $meeting = InfoMeetingLink::findByToken($token);
        if ($meeting === null) {
            return Inertia::render('public/info-meeting', ['state' => 'invalid'])->toResponse($request)->setStatusCode(404);
        }

        return Inertia::render('public/info-meeting', [
            'state' => $request->session()->get('info_meeting_submitted') === true ? 'submitted' : 'open',
            'organisme' => (string) (app(TenantContext::class)->current()->name ?? ''),
            'title' => $meeting->title,
            'day' => $meeting->day(),
            'form' => EntryForm::fields($meeting),
        ])->toResponse($request);
    }

    public function store(Request $request, string $token, InfoMeetingEntries $entries): RedirectResponse|SymfonyResponse
    {
        $meeting = InfoMeetingLink::findByToken($token);
        if ($meeting === null) {
            return Inertia::render('public/info-meeting', ['state' => 'invalid'])->toResponse($request)->setStatusCode(404);
        }
        $entries->submit($meeting, EntryForm::validate($meeting, $request->all()), InfoMeetingEntry::PUBLIC, null);

        return redirect()->route('info-meeting.public.show', $token)->with('info_meeting_submitted', true);
    }
}
