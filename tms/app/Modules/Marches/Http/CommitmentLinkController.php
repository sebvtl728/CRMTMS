<?php

namespace App\Modules\Marches\Http;

use App\Http\Controllers\Controller;
use App\Modules\Marches\Commitments\CommitmentFundingLink;
use App\Modules\Marches\Commitments\CommitmentSessionLink;
use App\Modules\Marches\Commitments\PublicCommitment;
use App\Modules\Marches\Links\FundingLinks;
use App\Modules\Marches\Links\SessionLinks;
use App\Modules\Sessions\Public\SessionLookup;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Files sessions under the lots of a commitment and links fundings to
 * them (marches.manage, routes). A link of another commitment is a 404.
 */
class CommitmentLinkController extends Controller
{
    public function __construct(private readonly SessionLinks $sessions, private readonly FundingLinks $fundings) {}

    /** Sessions the user may see whose training the lot covers, matching « q ». */
    public function searchSessions(Request $request, PublicCommitment $commitment, string $lotId): JsonResponse
    {
        $lot = CommitmentController::lot($commitment, $lotId);
        $trainings = $lot->trainingIds();
        $rows = SessionLookup::search(CommitmentController::user($request), (string) $request->query('q', ''), $trainings === [] ? null : $trainings);

        return response()->json(array_map(fn (array $s) => ['id' => $s['id'], 'label' => $s['label'], 'starts_on' => $s['starts_on'], 'ends_on' => $s['ends_on']], $rows));
    }

    public function attachSession(Request $request, PublicCommitment $commitment, string $lotId): RedirectResponse
    {
        $this->sessions->attach(CommitmentController::lot($commitment, $lotId), (string) $request->input('session_id'), CommitmentController::user($request));

        return back()->with('status', 'Session rattachée au lot.');
    }

    public function detachSession(Request $request, PublicCommitment $commitment, string $sessionId): RedirectResponse
    {
        abort_unless(CommitmentSessionLink::query()->where('training_session_id', $sessionId)
            ->whereIn('lot_id', $commitment->lots()->select('id'))->exists(), 404);
        $this->sessions->detach($sessionId, CommitmentController::user($request));

        return back()->with('status', 'Session détachée du lot.');
    }

    public function attachFunding(Request $request, PublicCommitment $commitment, string $lotId): RedirectResponse
    {
        $this->fundings->attach(CommitmentController::lot($commitment, $lotId), (string) $request->input('funding_id'), CommitmentController::user($request));

        return back()->with('status', 'Financement rattaché au lot.');
    }

    public function detachFunding(Request $request, PublicCommitment $commitment, string $fundingId): RedirectResponse
    {
        abort_unless(CommitmentFundingLink::query()->where('funding_id', $fundingId)
            ->whereIn('lot_id', $commitment->lots()->select('id'))->exists(), 404);
        $this->fundings->detach($fundingId, CommitmentController::user($request));

        return back()->with('status', 'Financement détaché du lot.');
    }
}
