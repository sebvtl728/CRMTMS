<?php

namespace App\Modules\Finance\Payments;

use App\Modules\Finance\Billing\Dossiers;
use App\Modules\Finance\Invoices\Invoice;
use App\Modules\Finance\Invoices\InvoiceStatus;
use App\Modules\Sessions\Public\DossierStates;

/**
 * « Soldé » of a dossier: a dossier « Facturé » (nothing left to invoice)
 * whose issued invoices all have nothing left to pay (Balances: TTC −
 * credit notes − allocations ≤ 0) is « Soldé »; back to « Facturé » as soon
 * as one of them is due again (a payment changed or deleted). Called inside
 * the transaction of the payment (after its invoices are locked) and of
 * the validation of an invoice or credit note, on the dossier row
 * (DossierStates). Any other state is left alone: « Réalisé » with
 * something still to invoice (a monthly dossier with months to come) is
 * never « Soldé », even when the invoices issued so far are paid.
 */
final class DossierSettlement
{
    public function __construct(private readonly DossierStates $states) {}

    /**
     * @param  list<string>  $dossierIds
     */
    public function follow(array $dossierIds): void
    {
        $dossierIds = array_values(array_unique(array_filter($dossierIds)));
        sort($dossierIds);
        foreach ($dossierIds as $dossierId) {
            $status = Dossiers::one($dossierId)['status'] ?? null;
            if ($status !== 'invoiced' && $status !== 'settled') {
                continue;
            }
            $paid = self::paid($dossierId);
            if ($paid && $status === 'invoiced') {
                $this->states->markSettled($dossierId);
            } elseif (! $paid && $status === 'settled') {
                $this->states->unmarkSettled($dossierId);
            }
        }
    }

    /** Every issued invoice of the dossier has nothing left to pay. */
    private static function paid(string $dossierId): bool
    {
        $ids = Invoice::query()->where('dossier_id', $dossierId)->where('kind', Invoice::INVOICE)
            ->whereIn('status', InvoiceStatus::values(InvoiceStatus::ISSUED))->pluck('id')->all();
        foreach (Balances::of($ids) as $balance) {
            if ($balance['remaining_cents'] > 0) {
                return false;
            }
        }

        return true;
    }
}
