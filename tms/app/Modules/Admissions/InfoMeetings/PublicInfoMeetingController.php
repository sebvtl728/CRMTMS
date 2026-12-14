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

    /** The personal form of a registered candidate: same page, greeted by first name. */
    public function showInvitation(Request $request, string $token): SymfonyResponse
    {
        $invitation = InfoMeetingInvitations::findByToken($token);
        $meeting = $invitation === null ? null : InfoMeeting::query()->find($invitation->info_meeting_id);
        if ($invitation === null || $meeting === null) {
            // A used link says « fiche envoyée » without relying on the session
            // (lost cookie, second click on « Envoyer »).
            return InfoMeetingInvitations::isUsed($token)
                ? Inertia::render('public/info-meeting', ['state' => 'submitted'])->toResponse($request)
                : Inertia::render('public/info-meeting', ['state' => 'invalid'])->toResponse($request)->setStatusCode(404);
        }

        return Inertia::render('public/info-meeting', [
            'state' => 'open',
            'organisme' => (string) (app(TenantContext::class)->current()->name ?? ''),
            'title' => $meeting->title,
            'day' => $meeting->day(),
            'first_name' => InfoMeetingInvitations::firstName($invitation),
            'form' => $fields = EntryForm::fields($meeting),
            // Personal link only: what is already known, to correct or complete.
            'prefill' => InfoMeetingInvitations::prefill($invitation, $meeting, $fields),
        ])->toResponse($request);
    }

    public function storeInvitation(Request $request, string $token, InfoMeetingInvitations $invitations): RedirectResponse|SymfonyResponse
    {
        $invitation = InfoMeetingInvitations::findByToken($token);
        $meeting = $invitation === null ? null : InfoMeeting::query()->find($invitation->info_meeting_id);
        if ($invitation === null || $meeting === null) {
            return InfoMeetingInvitations::isUsed($token)
                ? Inertia::render('public/info-meeting', ['state' => 'submitted'])->toResponse($request)
                : Inertia::render('public/info-meeting', ['state' => 'invalid'])->toResponse($request)->setStatusCode(404);
        }
        $invitations->submit($invitation, EntryForm::validate($meeting, $request->all()));

        return redirect()->route('info-meeting.public.invitation.show', $token)->with('info_meeting_submitted', true);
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
