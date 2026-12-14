<?php

namespace App\Modules\Admissions\InfoMeetings;

use App\Http\Controllers\Controller;
use App\Modules\Admissions\AdmissionsVisibility;
use App\Modules\Admissions\Candidatures\Candidature;
use App\Modules\Admissions\Candidatures\CandidatureController;
use App\Modules\Admissions\Permissions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Admissions › Infos collectives: list, form, page of a meeting (spec § 5).
 * The route binding answers 404 outside the view scope.
 */
class InfoMeetingController extends Controller
{
    public function index(Request $request): Response
    {
        $user = CandidatureController::user($request);
        $when = $request->query('when') === 'past' ? 'past' : 'upcoming';
        $today = now('Europe/Paris')->startOfDay();
        $query = AdmissionsVisibility::infoMeetings(InfoMeeting::query(), $user);
        $query = $when === 'past'
            ? $query->where('starts_at', '<', $today)->orderByDesc('starts_at')
            : $query->where('starts_at', '>=', $today)->orderBy('starts_at');
        $page = $query->orderBy('id')->paginate(25)->withQueryString();

        return Inertia::render('admissions/info-meetings/index', [
            'status' => $request->session()->get('status'),
            'when' => $when,
            'meetings' => InfoMeetingPresenter::page($page),
            'can' => ['create' => $user->can(Permissions::CANDIDATURES_UPDATE)],
        ]);
    }

    public function create(Request $request): Response
    {
        $user = CandidatureController::user($request);

        return Inertia::render('admissions/info-meetings/form', [
            'meeting' => null,
            'defaults' => ['origin_id' => InfoMeetingWriter::defaultOrigin(), 'responsible_user_id' => $user->id],
            'options' => InfoMeetingPresenter::options(),
        ]);
    }

    public function store(Request $request, InfoMeetingWriter $writer): RedirectResponse
    {
        $meeting = $writer->create($request->all(), CandidatureController::user($request));

        return to_route('admissions.info-meetings.show', $meeting)->with('status', 'Info collective créée.');
    }

    public function show(Request $request, InfoMeeting $infoMeeting): Response
    {
        $user = CandidatureController::user($request);

        return Inertia::render('admissions/info-meetings/show', [
            'status' => $request->session()->get('status'),
            ...InfoMeetingPresenter::show($infoMeeting, $user),
        ]);
    }

    public function edit(Request $request, InfoMeeting $infoMeeting): Response
    {
        self::authorizeOn($request, Permissions::CANDIDATURES_UPDATE, $infoMeeting);

        return Inertia::render('admissions/info-meetings/form', [
            'meeting' => InfoMeetingPresenter::form($infoMeeting),
            'defaults' => null,
            'options' => InfoMeetingPresenter::options(),
        ]);
    }

    public function update(Request $request, InfoMeeting $infoMeeting, InfoMeetingWriter $writer): RedirectResponse
    {
        self::authorizeOn($request, Permissions::CANDIDATURES_UPDATE, $infoMeeting);
        $writer->update($infoMeeting, $request->all(), CandidatureController::user($request));

        return to_route('admissions.info-meetings.show', $infoMeeting)->with('status', 'Info collective enregistrée.');
    }

    public function destroy(Request $request, InfoMeeting $infoMeeting, InfoMeetingWriter $writer): RedirectResponse
    {
        self::authorizeOn($request, Permissions::CANDIDATURES_DELETE, $infoMeeting);
        $writer->trash($infoMeeting);

        return to_route('admissions.info-meetings.index')->with('status', 'Info collective mise à la corbeille.');
    }

    /** Present / absent (or unmarked) for a candidature registered to the meeting, from its day on. */
    public function attendance(Request $request, InfoMeeting $infoMeeting, string $candidatureId): RedirectResponse
    {
        self::authorizeOn($request, Permissions::CANDIDATURES_UPDATE, $infoMeeting);
        abort_if($infoMeeting->trashed() || ! Str::isUuid($candidatureId), 404);
        $registered = Candidature::query()->where('info_meeting_id', $infoMeeting->id)->findOrFail($candidatureId);
        InfoMeetingRegistrations::mark($infoMeeting, $registered, $request->input('attendance'));

        return back()->with('status', 'Présence enregistrée.');
    }

    /** Takes a candidature off the meeting (its attendance with it). */
    public function unregister(Request $request, InfoMeeting $infoMeeting, string $candidatureId): RedirectResponse
    {
        self::authorizeOn($request, Permissions::CANDIDATURES_UPDATE, $infoMeeting);
        abort_if($infoMeeting->trashed() || ! Str::isUuid($candidatureId), 404);
        Candidature::query()->where('info_meeting_id', $infoMeeting->id)->findOrFail($candidatureId)
            ->update(['info_meeting_id' => null, 'info_meeting_attendance' => null]);

        return back()->with('status', 'Candidat retiré de l\'info collective.');
    }

    public static function authorizeOn(Request $request, string $permission, InfoMeeting $meeting): void
    {
        abort_unless(AdmissionsVisibility::allowsInfoMeeting(CandidatureController::user($request), $permission, $meeting), 403);
    }
}
