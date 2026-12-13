<?php

namespace App\Modules\Sessions\Dossiers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Users\User;
use App\Modules\Sessions\Sessions\TrainingSession;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * « Inscrire des particuliers » from a session (IndividualDossiers): the
 * route requires sessions.sessions.update and sessions.dossiers.update; the
 * session must be updatable by the user (SessionPolicy).
 */
final class IndividualDossierController extends Controller
{
    public function __invoke(Request $request, TrainingSession $trainingSession, IndividualDossiers $dossiers): RedirectResponse
    {
        Gate::authorize('update', $trainingSession);
        Gate::authorize('create', Dossier::class);
        $user = $request->user();
        assert($user instanceof User);

        $counts = $dossiers->create($user, $trainingSession, $request->only(['company_id', 'unit_price', 'entered_on', 'funding', 'trainees']));

        return back()->with('status', IndividualDossiers::summary($counts));
    }
}
