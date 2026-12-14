<?php

namespace App\Modules\Marches\Http;

use App\Http\Controllers\Controller;
use App\Modules\Marches\Blocks\LotChoices;
use App\Modules\Marches\Commitments\CommitmentFundingLink;
use App\Modules\Marches\Commitments\CommitmentLot;
use App\Modules\Marches\Commitments\CommitmentSessionLink;
use App\Modules\Marches\Commitments\PublicCommitment;
use App\Modules\Marches\Links\FundingLinks;
use App\Modules\Marches\Links\SessionFunding;
use App\Modules\Marches\Links\SessionLinks;
use App\Modules\Marches\MarchesVisibility;
use App\Modules\Marches\Permissions;
use App\Modules\Sessions\Public\SessionLookup;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Files sessions under the lots of a commitment and links fundings to
 * them (marches.manage, routes). A link of another commitment is a 404.
 */
class CommitmentLinkController extends Controller
{
    public function __construct(private readonly SessionLinks $sessions, private readonly FundingLinks $fundings) {}

    /** Chooses the lot of a dossier (« lot_id », empty: none): its fundings by the buyer are linked to it. */
    public function setDossierLot(Request $request, string $dossierId): RedirectResponse
    {
        $user = CommitmentController::user($request);
        abort_unless(Str::isUuid($dossierId), 404);
        $lotId = (string) $request->input('lot_id', '');
        $lot = null;
        if ($lotId !== '') {
            abort_unless(Str::isUuid($lotId), 404);
            $lot = CommitmentLot::query()->with('commitment')->findOrFail($lotId);
            abort_unless($lot->commitment !== null && MarchesVisibility::allows($user, Permissions::MANAGE, $lot->commitment), 404);
        }
        $this->fundings->setDossierLot($dossierId, $lot, $user);

        return back()->with('status', $lot === null ? 'Dossier détaché du marché.' : 'Dossier rattaché au lot.');
    }

    /** Sessions the user may see whose training the lot covers, matching « q ». */
    public function searchSessions(Request $request, PublicCommitment $commitment, string $lotId): JsonResponse
    {
        CommitmentController::manageable($request, $commitment);
        $lot = CommitmentController::lot($commitment, $lotId);
        $trainings = $lot->trainingIds();
        $rows = SessionLookup::search(CommitmentController::user($request), (string) $request->query('q', ''), $trainings === [] ? null : $trainings);
        // A session is filed under one lot only: the lot it already belongs to, shown and not attachable.
        $lots = $this->sessions->lotsOf(array_column($rows, 'id'));
        $commitments = PublicCommitment::query()->whereKey(collect($lots)->pluck('commitment_id')->unique()->values()->all())->get()->keyBy('id');
        $user = CommitmentController::user($request);
        $linked = function (string $id) use ($lots, $commitments, $user): ?string {
            $c = isset($lots[$id]) ? ($commitments[$lots[$id]->commitment_id] ?? null) : null;

            return match (true) {
                $c === null => null,
                MarchesVisibility::allows($user, Permissions::VIEW, $c) => LotChoices::label($c->title, $c->reference, $lots[$id]),
                default => 'Lot d\'un autre engagement',
            };
        };

        return response()->json(array_map(fn (array $s) => [
            'id' => $s['id'], 'label' => $s['label'], 'starts_on' => $s['starts_on'], 'ends_on' => $s['ends_on'],
            'capacity' => $s['capacity'], 'planned_hours' => $s['planned_hours'], 'linked_lot' => $linked($s['id']),
        ], $rows));
    }

    /** « Financer les stagiaires par ce marché »: an agreed funding of the buyer, linked to the lot, for each unfunded trainee of the session. */
    public function fundSession(Request $request, PublicCommitment $commitment, string $lotId, string $sessionId): RedirectResponse
    {
        CommitmentController::manageable($request, $commitment);
        abort_unless(Str::isUuid($sessionId), 404);
        $count = app(SessionFunding::class)->fund(CommitmentController::lot($commitment, $lotId), $sessionId, $request->all(), CommitmentController::user($request));

        return back()->with('status', $count > 1 ? "{$count} financements créés et rattachés au lot." : 'Financement créé et rattaché au lot.');
    }

    public function attachSession(Request $request, PublicCommitment $commitment, string $lotId): RedirectResponse
    {
        CommitmentController::manageable($request, $commitment);
        $this->sessions->attach(CommitmentController::lot($commitment, $lotId), (string) $request->input('session_id'), CommitmentController::user($request));

        return back()->with('status', 'Session rattachée au lot.');
    }

    public function detachSession(Request $request, PublicCommitment $commitment, string $sessionId): RedirectResponse
    {
        CommitmentController::manageable($request, $commitment);
        abort_unless(CommitmentSessionLink::query()->where('training_session_id', $sessionId)
            ->whereIn('lot_id', $commitment->lots()->select('id'))->exists(), 404);
        $this->sessions->detach($sessionId, CommitmentController::user($request));

        return back()->with('status', 'Session détachée du lot.');
    }

    /** « N° d'action Région » of a filed session (export plateforme Région, M6b). */
    public function setRegionAction(Request $request, PublicCommitment $commitment, string $sessionId): RedirectResponse
    {
        CommitmentController::manageable($request, $commitment);
        abort_unless(Str::isUuid($sessionId), 404);
        $this->sessions->setRegionActionNumber($commitment, $sessionId, (string) $request->input('region_action_number', ''), CommitmentController::user($request));

        return back()->with('status', 'N° d\'action Région enregistré.');
    }

    public function attachFunding(Request $request, PublicCommitment $commitment, string $lotId): RedirectResponse
    {
        CommitmentController::manageable($request, $commitment);
        $this->fundings->attach(CommitmentController::lot($commitment, $lotId), (string) $request->input('funding_id'), CommitmentController::user($request));

        return back()->with('status', 'Financement rattaché au lot.');
    }

    public function detachFunding(Request $request, PublicCommitment $commitment, string $fundingId): RedirectResponse
    {
        CommitmentController::manageable($request, $commitment);
        abort_unless(CommitmentFundingLink::query()->where('funding_id', $fundingId)
            ->whereIn('lot_id', $commitment->lots()->select('id'))->exists(), 404);
        $this->fundings->detach($fundingId, CommitmentController::user($request));

        return back()->with('status', 'Financement détaché du lot.');
    }
}
