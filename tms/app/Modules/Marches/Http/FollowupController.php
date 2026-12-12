<?php

namespace App\Modules\Marches\Http;

use App\Http\Controllers\Controller;
use App\Modules\Core\Users\User;
use App\Modules\Marches\Orientation\Followups;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Marchés › « Suivis à 6 mois »: the follow-ups to record for the commitments the user is responsible for (M5). */
final class FollowupController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return Inertia::render('marches/followups', ['followups' => Followups::pending($user)]);
    }
}
