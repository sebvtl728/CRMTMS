<?php

namespace App\Modules\Admissions\InfoMeetings;

use App\Exceptions\UserFacingHttpException;
use App\Http\Controllers\Controller;
use App\Modules\Admissions\AdmissionsVisibility;
use App\Modules\Admissions\Candidatures\Candidature;
use App\Modules\Admissions\Candidatures\CandidatureController;
use App\Modules\Admissions\Candidatures\CandidatureWriter;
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
        abort_unless(InfoMeetingDas::menu($user), 403);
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
            'can' => ['create' => $user->can(Permissions::INFO_MEETINGS_MANAGE)],
            'das_switches' => InfoMeetingDas::switches($user),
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
        self::authorizeOn($request, Permissions::INFO_MEETINGS_MANAGE, $infoMeeting);

        return Inertia::render('admissions/info-meetings/form', [
            'meeting' => InfoMeetingPresenter::form($infoMeeting),
            'defaults' => null,
            'options' => InfoMeetingPresenter::options($infoMeeting->das_id),
        ]);
    }

    public function update(Request $request, InfoMeeting $infoMeeting, InfoMeetingWriter $writer): RedirectResponse
    {
        self::authorizeOn($request, Permissions::INFO_MEETINGS_MANAGE, $infoMeeting);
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
        self::authorizeOn($request, Permissions::INFO_MEETINGS_MANAGE, $infoMeeting);
        abort_if($infoMeeting->trashed() || ! Str::isUuid($candidatureId), 404);
        abort_unless(InfoMeetingRegistration::query()->where('info_meeting_id', $infoMeeting->id)->where('candidature_id', $candidatureId)->exists(), 404);
        $registered = Candidature::query()->findOrFail($candidatureId);
        InfoMeetingRegistrations::mark($infoMeeting, $registered, $request->input('attendance'));

        return back()->with('status', 'Présence enregistrée.');
    }

    /** Takes a candidature off the meeting (its attendance with it). */
    public function unregister(Request $request, InfoMeeting $infoMeeting, string $candidatureId): RedirectResponse
    {
        self::authorizeOn($request, Permissions::INFO_MEETINGS_MANAGE, $infoMeeting);
        abort_if($infoMeeting->trashed() || ! Str::isUuid($candidatureId), 404);
        Candidature::query()->where('info_meeting_id', $infoMeeting->id)->findOrFail($candidatureId)
            ->update(['info_meeting_id' => null, 'info_meeting_attendance' => null]);

        return back()->with('status', 'Candidat retiré de l\'info collective.');
    }

    /** « Envoyer le test à tous » : the present candidates still « Identifié ». */
    public function sendTests(Request $request, InfoMeeting $infoMeeting, InfoMeetingFollowUp $followUp): RedirectResponse
    {
        self::authorizeFollowUp($request, $infoMeeting, Permissions::POSITIONING_MANAGE);
        $result = $followUp->sendTests($infoMeeting, $request->user());
        $skipped = collect($result['skipped'])->map(fn (string $why, string $name) => $name.' ('.$why.')')->implode(', ');

        return back()->with('status', $result['sent'].' test(s) envoyé(s).'.($skipped === '' ? '' : ' Non envoyé : '.$skipped.'.'));
    }

    /** The pathway of a present candidate, chosen from the follow-up before the test. */
    public function pathway(Request $request, InfoMeeting $infoMeeting, string $candidatureId, CandidatureWriter $writer): RedirectResponse
    {
        self::authorizeFollowUp($request, $infoMeeting);
        abort_unless(Str::isUuid($candidatureId), 404);
        $candidature = Candidature::query()->where('info_meeting_id', $infoMeeting->id)->findOrFail($candidatureId);
        $writer->update($candidature, ['pathway' => $request->input('pathway')], $request->user());

        return back()->with('status', 'Parcours enregistré.');
    }

    /** « Réinscrire » one absent candidate to another meeting. */
    public function move(Request $request, InfoMeeting $infoMeeting, string $candidatureId): RedirectResponse
    {
        self::authorizeFollowUp($request, $infoMeeting);
        $candidature = self::absent($infoMeeting, $candidatureId);
        InfoMeetingRegistrations::move($infoMeeting, $candidature, (string) $request->input('info_meeting_id'), $request->user());

        return back()->with('status', 'Candidat réinscrit.');
    }

    /** « Réinscrire tous les absents ». */
    public function moveAbsents(Request $request, InfoMeeting $infoMeeting, InfoMeetingFollowUp $followUp): RedirectResponse
    {
        self::authorizeFollowUp($request, $infoMeeting);
        $result = $followUp->moveAbsents($infoMeeting, (string) $request->input('info_meeting_id'), $request->user());

        return back()->with('status', $result['moved'].' absent(s) réinscrit(s).'
            .($result['skipped'] > 0 ? ' '.$result['skipped'].' non réinscrit(s) : leur formation n\'est pas présentée à cette info collective.' : ''));
    }

    /** « Relancer » one absent candidate by e-mail. */
    public function remind(Request $request, InfoMeeting $infoMeeting, string $candidatureId, InfoMeetingFollowUp $followUp): RedirectResponse
    {
        self::authorizeFollowUp($request, $infoMeeting);
        $followUp->remind($infoMeeting, self::absent($infoMeeting, $candidatureId));

        return back()->with('status', 'Relance envoyée.');
    }

    /** « Relancer tous les absents » not reminded yet. */
    public function remindAbsents(Request $request, InfoMeeting $infoMeeting, InfoMeetingFollowUp $followUp): RedirectResponse
    {
        self::authorizeFollowUp($request, $infoMeeting);
        $result = $followUp->remindAbsents($infoMeeting);

        return back()->with('status', $result['sent'].' relance(s) envoyée(s).'
            .($result['without_email'] > 0 ? ' '.$result['without_email'].' absent sans adresse e-mail.' : ''));
    }

    private static function authorizeFollowUp(Request $request, InfoMeeting $meeting, string $permission = Permissions::INFO_MEETINGS_MANAGE): void
    {
        self::authorizeOn($request, $permission, $meeting);
        if (! InfoMeetingFollowUp::open($meeting)) {
            throw new UserFacingHttpException(409, 'La suite d\'une info collective se fait à partir de son jour.');
        }
    }

    /** An absent candidate still registered to the meeting (409 otherwise). */
    private static function absent(InfoMeeting $meeting, string $candidatureId): Candidature
    {
        abort_unless(Str::isUuid($candidatureId), 404);
        $candidature = Candidature::query()->findOrFail($candidatureId);
        if ($candidature->info_meeting_id !== $meeting->id || $candidature->info_meeting_attendance !== 'absent') {
            throw new UserFacingHttpException(409, 'Ce candidat n\'est pas absent de cette info collective, ou il a déjà été réinscrit.');
        }

        return $candidature;
    }

    public static function authorizeOn(Request $request, string $permission, InfoMeeting $meeting): void
    {
        abort_unless(AdmissionsVisibility::allowsInfoMeeting(CandidatureController::user($request), $permission, $meeting), 403);
    }
}
