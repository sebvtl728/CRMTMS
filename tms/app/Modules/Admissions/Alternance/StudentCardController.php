<?php

namespace App\Modules\Admissions\Alternance;

use App\Exceptions\UserFacingHttpException;
use App\Http\Controllers\Controller;
use App\Modules\Admissions\Candidatures\Candidature;
use App\Modules\Admissions\Candidatures\CandidatureController;
use App\Modules\Admissions\Candidatures\CandidatureFiles;
use App\Modules\Admissions\Permissions;
use App\Modules\Core\Signatures\SignatureDrawing;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** « Carte d'étudiant des métiers »: the PDF (view right on the candidature) and the signature of its holder, drawn on the spot (update right). */
class StudentCardController extends Controller
{
    public function show(Request $request, Candidature $candidature, StudentCard $card): Response
    {
        CandidatureController::authorizeOn(CandidatureController::user($request), Permissions::CANDIDATURES_VIEW, $candidature);

        return response($card->pdf($candidature), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.StudentCard::fileName($candidature).'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function sign(Request $request, Candidature $candidature, CandidatureFiles $files): RedirectResponse
    {
        $user = CandidatureController::user($request);
        CandidatureController::authorizeOn($user, Permissions::CANDIDATURES_UPDATE, $candidature);
        if (StudentCard::contract($candidature) === null) {
            throw new UserFacingHttpException(409, StudentCard::NO_CONTRACT);
        }
        $files->storeCardSignature($candidature, SignatureDrawing::decode($request->string('drawing')->toString()), $user);

        return back()->with('status', 'Signature enregistrée.');
    }
}
