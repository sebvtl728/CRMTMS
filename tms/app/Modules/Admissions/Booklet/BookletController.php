<?php

namespace App\Modules\Admissions\Booklet;

use App\Exceptions\UserFacingHttpException;
use App\Http\Controllers\Controller;
use App\Modules\Admissions\Candidatures\Candidature;
use App\Modules\Admissions\Candidatures\CandidatureController;
use App\Modules\Admissions\Permissions;
use App\Modules\Sessions\Public\FollowUpBooklets;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * « Livret d'apprentissage (PDF) » of a candidature with a contract (view
 * right on it), rendered by the follow-up booklet of its dossier; and the
 * former addresses of the apprenticeship booklet's screens (admissions/
 * livret…), now redirected to Formation › Livrets.
 */
class BookletController extends Controller
{
    public const NO_DOSSIER = 'Le livret s\'ouvre à la création du dossier.';

    public function show(Request $request, Candidature $candidature): Response
    {
        CandidatureController::authorizeOn(CandidatureController::user($request), Permissions::CANDIDATURES_VIEW, $candidature);
        if ($candidature->dossier_id === null) {
            throw new UserFacingHttpException(409, self::NO_DOSSIER);
        }

        return response(FollowUpBooklets::companyPdf($candidature->dossier_id, $candidature->person_id), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.ApprenticeshipHeader::fileName($candidature).'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /** admissions/livret: the list of the follow-up booklets with a company part. */
    public function redirectIndex(): RedirectResponse
    {
        return redirect('/livrets?partie=entreprise', 301);
    }

    /** admissions/livret/{candidature}: the « Entreprise » part of the apprentice's booklet (the candidature without dossier). */
    public function redirectShow(Candidature $bookletCandidature): RedirectResponse
    {
        $c = $bookletCandidature;

        return redirect($c->dossier_id === null
            ? route('admissions.candidatures.show', $c, false)
            : route('sessions.booklets.show', [$c->dossier_id, $c->person_id, 'partie' => 'entreprise'], false), 301);
    }

    /** admissions/livret/{candidature}/livret.pdf: the PDF of the follow-up booklet. */
    public function redirectPdf(Candidature $bookletCandidature): RedirectResponse
    {
        $c = $bookletCandidature;
        if ($c->dossier_id === null) {
            throw new UserFacingHttpException(409, self::NO_DOSSIER);
        }

        return redirect(route('sessions.booklets.company.pdf', [$c->dossier_id, $c->person_id], false), 301);
    }
}
