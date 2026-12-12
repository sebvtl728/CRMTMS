<?php

namespace App\Modules\Marches\Http;

use App\Http\Controllers\Controller;
use App\Modules\Finance\Public\CommitmentInvoices;
use App\Modules\Marches\Billing\BillingLocks;
use App\Modules\Marches\Billing\CommitmentBilling;
use App\Modules\Marches\Billing\InstallmentWriter;
use App\Modules\Marches\Commitments\PublicCommitment;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Invoicing a commitment from its page (spec M4 § 5.9, § 5.10): marches.manage
 * on the commitment and the management of every invoice (as a free invoice).
 * One draft opens it in Finance; several go back to the page.
 */
final class CommitmentBillingController extends Controller
{
    public function store(Request $request, PublicCommitment $commitment, CommitmentBilling $billing): RedirectResponse
    {
        CommitmentController::manageable($request, $commitment);
        $user = CommitmentController::user($request);
        abort_unless(CommitmentInvoices::canDraft($user), 403);
        $this->rememberCompany($request, $commitment);

        $made = $billing->draft($commitment->fresh(), $request->only(['kind', 'from', 'to', 'installment_id']), $user);

        return count($made) === 1
            ? redirect($made[0]['url'])->with('status', 'Brouillon de facture créé.')
            : back()->with('status', count($made).' brouillons créés.');
    }

    public function installments(Request $request, PublicCommitment $commitment, InstallmentWriter $writer): RedirectResponse
    {
        CommitmentController::manageable($request, $commitment);
        $rows = $request->input('installments', []);
        $writer->save($commitment, is_array($rows) ? array_values($rows) : [], CommitmentController::user($request));

        return back()->with('status', 'Échéancier enregistré.');
    }

    /** The company invoicing the market, chosen at the first invoice and kept (no change once a piece is issued). */
    private function rememberCompany(Request $request, PublicCommitment $commitment): void
    {
        $companyId = $request->input('company_id');
        if (! is_string($companyId) || $companyId === '' || $companyId === $commitment->company_id) {
            return;
        }
        $request->validate(['company_id' => ['uuid', Rule::exists('companies', 'id')->whereNull('deleted_at')]], ['company_id.*' => 'Société inconnue.']);
        DB::transaction(function () use ($commitment, $companyId): void {
            $locked = PublicCommitment::query()->lockForUpdate()->findOrFail($commitment->id);
            if ($locked->company_id !== null && BillingLocks::commitmentInvoiced($locked->id)) {
                throw ValidationException::withMessages(['company_id' => 'Cet engagement a des factures validées : sa société ne change plus.']);
            }
            $locked->forceFill(['company_id' => $companyId])->save();
        });
    }
}
