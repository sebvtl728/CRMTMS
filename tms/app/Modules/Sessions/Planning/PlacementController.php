<?php

namespace App\Modules\Sessions\Planning;

use App\Http\Controllers\Controller;
use App\Modules\Crm\Public\DuplicateOrganisation;
use App\Modules\Crm\Public\DuplicateTrainee;
use App\Modules\Crm\Public\Fiches;
use App\Modules\Crm\Public\Trainees;
use App\Modules\Sessions\Enrolments\Enrolment;
use App\Modules\Sessions\Sessions\TrainingSession;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Placement periods of the « Planning » tab of a session and the placement
 * of each trainee (host entreprise, tutor, own dates): sessions.seances.manage
 * with its scope on the session; a period or an enrolment of another
 * session is a 404.
 */
class PlacementController extends Controller
{
    public function store(Request $request, TrainingSession $trainingSession): RedirectResponse
    {
        SeanceController::authorizeManage($request, $trainingSession);

        PlacementPeriods::save($trainingSession, $request->all());

        return self::back($trainingSession, 'Période de stage ajoutée.');
    }

    public function update(Request $request, TrainingSession $trainingSession, PlacementPeriod $placementPeriod): RedirectResponse
    {
        SeanceController::authorizeManage($request, $trainingSession);
        self::assertOf($trainingSession, $placementPeriod);

        PlacementPeriods::save($trainingSession, $request->all(), $placementPeriod);

        return self::back($trainingSession, 'Période de stage enregistrée.');
    }

    public function destroy(Request $request, TrainingSession $trainingSession, PlacementPeriod $placementPeriod): RedirectResponse
    {
        SeanceController::authorizeManage($request, $trainingSession);
        self::assertOf($trainingSession, $placementPeriod);

        PlacementPeriods::delete($placementPeriod);

        return self::back($trainingSession, 'Période de stage supprimée.');
    }

    /** « Annuler ces séances »: the séances of the group on the common dates of the placement. */
    public function cancelSeances(Request $request, TrainingSession $trainingSession, PlacementPeriod $placementPeriod): RedirectResponse
    {
        SeanceController::authorizeManage($request, $trainingSession);
        self::assertOf($trainingSession, $placementPeriod);

        $count = PlacementPeriods::cancelSeancesDuring($placementPeriod);

        return self::back($trainingSession, $count === 1 ? '1 séance annulée pendant le stage.' : "$count séances annulées pendant le stage.");
    }

    /** « Dispenser »: a trainee with own dates, from the séances of his own placement. */
    public function exemptSeances(Request $request, TrainingSession $trainingSession, PlacementPeriod $placementPeriod, Enrolment $enrolment, Fiches $fiches): RedirectResponse
    {
        SeanceController::authorizeManage($request, $trainingSession);
        self::assertOf($trainingSession, $placementPeriod);
        abort_unless($enrolment->training_session_id === $trainingSession->id, 404);

        $count = PlacementPeriods::exemptOwnDates($placementPeriod, $enrolment);
        $name = $fiches->personLabels([(string) $enrolment->person_id])[$enrolment->person_id]['label'] ?? 'Le stagiaire';

        return self::back($trainingSession, $name.' dispensé de '.($count === 1 ? '1 séance' : "$count séances").' pendant son stage.');
    }

    /** An extra placement of one trainee (stage individuel). */
    public function storeIndividual(Request $request, TrainingSession $trainingSession, Enrolment $enrolment): RedirectResponse
    {
        SeanceController::authorizeManage($request, $trainingSession);
        abort_unless($enrolment->training_session_id === $trainingSession->id, 404);

        PlacementPeriods::saveIndividual($trainingSession, $enrolment, $request->all());

        return self::back($trainingSession, 'Stage ajouté.');
    }

    public function updateIndividual(Request $request, TrainingSession $trainingSession, PlacementPeriod $placementPeriod): RedirectResponse
    {
        SeanceController::authorizeManage($request, $trainingSession);
        $enrolment = self::individualOf($trainingSession, $placementPeriod);

        PlacementPeriods::saveIndividual($trainingSession, $enrolment, $request->all(), $placementPeriod);

        return self::back($trainingSession, 'Stage enregistré.');
    }

    /** « Dispenser »: the trainee of an extra placement, from the séances of the group during it. */
    public function exemptIndividual(Request $request, TrainingSession $trainingSession, PlacementPeriod $placementPeriod, Fiches $fiches): RedirectResponse
    {
        SeanceController::authorizeManage($request, $trainingSession);
        $enrolment = self::individualOf($trainingSession, $placementPeriod);

        $count = PlacementPeriods::exemptIndividual($placementPeriod);
        $name = $fiches->personLabels([(string) $enrolment->person_id])[$enrolment->person_id]['label'] ?? 'Le stagiaire';

        return self::back($trainingSession, $name.' dispensé de '.($count === 1 ? '1 séance' : "$count séances").' pendant son stage.');
    }

    /** The enrolment of an extra placement of the session; a common period is a 404. */
    private static function individualOf(TrainingSession $session, PlacementPeriod $period): Enrolment
    {
        self::assertOf($session, $period);
        abort_unless($period->isIndividual(), 404);

        return Enrolment::query()->findOrFail($period->enrolment_id);
    }

    public function host(Request $request, TrainingSession $trainingSession, PlacementPeriod $placementPeriod, Enrolment $enrolment): RedirectResponse
    {
        SeanceController::authorizeManage($request, $trainingSession);
        self::assertOf($trainingSession, $placementPeriod);
        abort_unless($enrolment->training_session_id === $trainingSession->id, 404);

        PlacementPeriods::setHost($placementPeriod, $enrolment, $request->all());

        return self::back($trainingSession, 'Stage du stagiaire enregistré.');
    }

    public function removeHost(Request $request, TrainingSession $trainingSession, PlacementPeriod $placementPeriod, Enrolment $enrolment): RedirectResponse
    {
        SeanceController::authorizeManage($request, $trainingSession);
        self::assertOf($trainingSession, $placementPeriod);
        abort_unless($enrolment->training_session_id === $trainingSession->id, 404);

        PlacementPeriods::removeHost($placementPeriod, $enrolment);

        return self::back($trainingSession, 'Stage du stagiaire retiré.');
    }

    /**
     * Entreprises of the organisme to host a trainee (identity only, out of
     * the trash), never cached.
     */
    public function organisations(Request $request, TrainingSession $trainingSession, Fiches $fiches): JsonResponse
    {
        SeanceController::authorizeManage($request, $trainingSession);
        $q = $request->query('q');

        return response()->json(['entreprises' => is_string($q) && mb_strlen(trim($q)) >= 2 ? $fiches->searchOrganisations(mb_substr($q, 0, 100)) : []])
            ->header('Cache-Control', 'no-store, private');
    }

    /**
     * People of the organisme to be a tutor (identity only, the employees of
     * the host entreprise first), never cached.
     */
    public function people(Request $request, TrainingSession $trainingSession, Trainees $trainees): JsonResponse
    {
        SeanceController::authorizeManage($request, $trainingSession);
        $q = $request->query('q');
        $organisation = $request->query('organisation');

        return response()->json(['personnes' => is_string($q) && mb_strlen(trim($q)) >= 2
            ? $trainees->search(mb_substr($q, 0, 100), is_string($organisation) ? $organisation : null)
            : []])->header('Cache-Control', 'no-store, private');
    }

    /**
     * Quick creation of a tutor (an ordinary person of the CRM, employed by
     * the host entreprise when given); a similar person is reported (409)
     * unless confirmed.
     */
    public function storePerson(Request $request, TrainingSession $trainingSession, Trainees $trainees): JsonResponse
    {
        SeanceController::authorizeManage($request, $trainingSession);
        $organisation = $request->input('organisation_id');
        try {
            $id = $trainees->create([
                ...$request->only(['civility', 'first_name', 'last_name', 'email', 'phone', 'mobile']),
                'organisation_id' => is_string($organisation) && $organisation !== '' ? $organisation : null,
                'confirm_duplicate' => $request->boolean('confirm_duplicate'),
            ]);
        } catch (DuplicateTrainee $e) {
            return response()->json(['message' => DuplicateTrainee::MESSAGE, 'duplicates' => $e->candidates], 409);
        }

        return response()->json(['id' => $id], 201);
    }

    /**
     * Quick creation of the host entreprise (an ordinary entreprise of the
     * CRM); a similar one is reported (409) unless confirmed, a known SIRET
     * refused (422).
     */
    public function storeOrganisation(Request $request, TrainingSession $trainingSession, Fiches $fiches): JsonResponse
    {
        SeanceController::authorizeManage($request, $trainingSession);
        try {
            $organisation = $fiches->createOrganisation([
                ...$request->only(['name', 'siret', 'email', 'phone', 'postal_code', 'city']),
                'confirm_duplicate' => $request->boolean('confirm_duplicate'),
            ]);
        } catch (DuplicateOrganisation $e) {
            return response()->json(['message' => DuplicateOrganisation::MESSAGE, 'duplicates' => $e->candidates], 409);
        }

        return response()->json($organisation, 201);
    }

    private static function assertOf(TrainingSession $session, PlacementPeriod $period): void
    {
        abort_unless($period->training_session_id === $session->id, 404);
    }

    private static function back(TrainingSession $session, string $status): RedirectResponse
    {
        $end = SessionEnd::told($session, $session->ends_on->toDateString());

        return to_route('sessions.show', $session)->with('status', $status.$end['status'])->with('warning', $end['warning']);
    }
}
