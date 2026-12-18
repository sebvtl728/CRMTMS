<?php

namespace App\Modules\Admissions\InfoMeetings;

use App\Http\Controllers\Controller;
use App\Modules\Admissions\Candidatures\CandidatureController;
use App\Modules\Admissions\Permissions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * The review of the records of an information meeting (right to update the
 * meeting, 404 for a record of another meeting).
 */
class EntryReviewController extends Controller
{
    public function preview(Request $request, InfoMeeting $infoMeeting, string $entry, EntryReview $review): JsonResponse
    {
        InfoMeetingController::authorizeOn($request, Permissions::INFO_MEETINGS_VALIDATE, $infoMeeting);
        $personId = $request->query('person_id');

        return response()->json($review->preview(self::entry($infoMeeting, $entry), is_string($personId) && Str::isUuid($personId) ? $personId : null, CandidatureController::user($request)));
    }

    public function approve(Request $request, InfoMeeting $infoMeeting, string $entry, EntryReview $review): RedirectResponse
    {
        InfoMeetingController::authorizeOn($request, Permissions::INFO_MEETINGS_VALIDATE, $infoMeeting);
        $personId = $request->input('person_id');
        $replace = $request->input('replace', []);
        $done = $review->validate(self::entry($infoMeeting, $entry), [
            'person_id' => is_string($personId) && $personId !== '' ? $personId : null,
            'replace' => is_array($replace) ? array_values(array_filter($replace, 'is_string')) : [],
        ], CandidatureController::user($request));

        return back()->with('status', self::message('Fiche validée.', $done['notes']));
    }

    public function update(Request $request, InfoMeeting $infoMeeting, string $entry, EntryReview $review): RedirectResponse
    {
        InfoMeetingController::authorizeOn($request, Permissions::INFO_MEETINGS_VALIDATE, $infoMeeting);
        abort_if($infoMeeting->trashed(), 404);
        $review->correct(self::entry($infoMeeting, $entry), $request->all(), CandidatureController::user($request));

        return back()->with('status', 'Fiche corrigée.');
    }

    public function discard(Request $request, InfoMeeting $infoMeeting, string $entry, EntryReview $review): RedirectResponse
    {
        InfoMeetingController::authorizeOn($request, Permissions::INFO_MEETINGS_VALIDATE, $infoMeeting);
        $reason = $request->input('reason');
        $review->discard(self::entry($infoMeeting, $entry), is_string($reason) ? $reason : null, CandidatureController::user($request));

        return back()->with('status', 'Fiche écartée.');
    }

    public function validateAll(Request $request, InfoMeeting $infoMeeting, EntryReview $review): RedirectResponse
    {
        InfoMeetingController::authorizeOn($request, Permissions::INFO_MEETINGS_VALIDATE, $infoMeeting);
        $count = $review->validateAllWithoutSimilar($infoMeeting, CandidatureController::user($request));

        return back()->with('status', $count === 0 ? 'Aucune fiche à valider sans vérification.' : "{$count} fiche(s) validée(s).");
    }

    public function store(Request $request, InfoMeeting $infoMeeting, EntryReview $review): RedirectResponse
    {
        InfoMeetingController::authorizeOn($request, Permissions::INFO_MEETINGS_MANAGE, $infoMeeting);
        abort_if($infoMeeting->trashed(), 404);
        $done = $review->addByStaff($infoMeeting, $request->all(), CandidatureController::user($request));

        return back()->with('status', $done['entry']->status === InfoMeetingEntry::VALIDATED
            ? self::message('Fiche ajoutée et validée.', $done['notes'])
            : 'Fiche ajoutée : une personne semblable existe, vérifiez-la dans la liste.');
    }

    private static function entry(InfoMeeting $meeting, string $id): InfoMeetingEntry
    {
        abort_unless(Str::isUuid($id), 404);

        return $meeting->entries()->findOrFail($id);
    }

    /** @param  list<string>  $notes */
    private static function message(string $done, array $notes): string
    {
        return $notes === [] ? $done : $done.' '.implode(' ', array_unique($notes));
    }
}
