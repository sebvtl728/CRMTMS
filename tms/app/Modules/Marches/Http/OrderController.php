<?php

namespace App\Modules\Marches\Http;

use App\Http\Controllers\Controller;
use App\Modules\Marches\Commitments\PublicCommitment;
use App\Modules\Marches\Orders\CommitmentOrder;
use App\Modules\Marches\Orders\OrderWriter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Purchase orders of a commitment (spec M2 § 4), within the manage scope. */
final class OrderController extends Controller
{
    public function __construct(private readonly OrderWriter $writer) {}

    public function save(Request $request, PublicCommitment $commitment): RedirectResponse
    {
        CommitmentController::manageable($request, $commitment);
        $order = $this->writer->save($commitment, $request->all(), CommitmentController::user($request));
        $warning = OrderWriter::periodWarning($order, $commitment);

        return back()->with('status', $warning === null ? 'Bon de commande enregistré.' : 'Bon de commande enregistré. '.$warning);
    }

    public function destroy(Request $request, PublicCommitment $commitment, string $orderId): RedirectResponse
    {
        CommitmentController::manageable($request, $commitment);
        $order = CommitmentOrder::query()->where('commitment_id', $commitment->id)->whereKey($orderId)->firstOrFail();
        $this->writer->delete($order, CommitmentController::user($request));

        return back()->with('status', 'Bon de commande supprimé.');
    }
}
