<?php

namespace App\Modules\Admissions\Booklet;

use App\Http\Controllers\Controller;
use App\Modules\Admissions\Candidatures\Candidature;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * The trainer's part of a monthly page: centre observations, visa, and
 * « Signé sur papier » for the apprentice's or the tutor's part. A centre
 * page is the follow-up booklet's (BookletMonths::centre*).
 */
final class BookletMonthController extends Controller
{
    public function observations(Request $request, Candidature $bookletCandidature, string $month, string $place): RedirectResponse
    {
        $observations = $request->input('observations');
        $observations = is_array($observations) ? $observations : [];
        if ($place === BookletMonth::CENTRE) {
            BookletMonths::centreObservations($bookletCandidature, $month, $observations, $request->user());
        } else {
            BookletMonths::saveObservations(BookletMonths::page($bookletCandidature, $month, $place), $observations, $request->user());
        }

        return back()->with('success', 'Observations enregistrées.');
    }

    public function visa(Request $request, Candidature $bookletCandidature, string $month, string $place): RedirectResponse
    {
        if ($place === BookletMonth::CENTRE) {
            BookletMonths::centreVisa($bookletCandidature, $month, $request->user());
        } else {
            BookletMonths::visa(BookletMonths::page($bookletCandidature, $month, $place), $request->user());
        }

        return back()->with('success', 'Page visée.');
    }

    public function unvisa(Request $request, Candidature $bookletCandidature, string $month, string $place): RedirectResponse
    {
        if ($place === BookletMonth::CENTRE) {
            BookletMonths::centreUnvisa($bookletCandidature, $month, $request->user());
        } else {
            BookletMonths::unvisa(BookletMonths::page($bookletCandidature, $month, $place), $request->user());
        }

        return back()->with('success', 'Visa retiré.');
    }

    public function paper(Request $request, Candidature $bookletCandidature, string $month, string $signer): RedirectResponse
    {
        BookletMonths::markPaper($bookletCandidature, $month, $signer, $request->user());

        return back()->with('success', 'Noté : signé sur papier.');
    }
}
