<?php

namespace App\Modules\Finance\Funders;

use App\Modules\Finance\Invoices\Invoice;
use App\Modules\Finance\Invoices\InvoiceStatus;
use App\Modules\Finance\Payments\Balances;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * What each funder owes (spec 2026-11-30 § 4), in integer cents TTC, from
 * the issued invoices addressed to its fiche (of a dossier or free, as
 * funder or as contractor) - the rule of Balances:
 *
 *   billed    = Σ TTC − Σ |TTC| of the validated credit notes correcting them
 *   paid      = Σ payment allocations
 *   remaining = billed − paid
 *   overdue   = Σ remaining > 0 of the invoices due before today (Paris)
 *
 * One query whatever the number of funders.
 *
 * @phpstan-type FunderBalance array{billed_cents: int, paid_cents: int, remaining_cents: int, overdue_cents: int, invoices: int}
 */
final class FunderBalances
{
    /**
     * @param  list<string>  $organisationIds
     * @return array<string, FunderBalance> keyed by fiche id (those with an issued invoice)
     */
    public static function of(array $organisationIds): array
    {
        $ids = array_values(array_unique(array_filter($organisationIds, fn (string $id) => Str::isUuid($id))));
        if ($ids === []) {
            return [];
        }
        $invoices = DB::table('invoices as i')
            ->where('i.recipient_type', 'organisation')
            ->whereIn('i.recipient_id', $ids)
            ->where('i.kind', Invoice::INVOICE)
            ->whereIn('i.status', InvoiceStatus::values(InvoiceStatus::ISSUED))
            ->select('i.recipient_id', 'i.total_ttc_cents', 'i.due_on')
            ->selectSub(Balances::credited(), 'credited_cents')
            ->selectSub(Balances::paid(), 'paid_cents');

        $rows = DB::query()->fromSub($invoices, 'b')
            ->groupBy('b.recipient_id')
            ->selectRaw('b.recipient_id, sum(b.total_ttc_cents - b.credited_cents) as billed, sum(b.paid_cents) as paid, count(*) as invoices')
            ->selectRaw('sum(case when b.total_ttc_cents - b.credited_cents - b.paid_cents > 0 and b.due_on < ? then b.total_ttc_cents - b.credited_cents - b.paid_cents else 0 end) as overdue', [Balances::today()])
            ->get();

        $balances = [];
        foreach ($rows as $row) {
            $billed = (int) $row->billed;
            $paid = (int) $row->paid;
            $balances[(string) $row->recipient_id] = [
                'billed_cents' => $billed,
                'paid_cents' => $paid,
                'remaining_cents' => $billed - $paid,
                'overdue_cents' => (int) $row->overdue,
                'invoices' => (int) $row->invoices,
            ];
        }

        return $balances;
    }

    /**
     * @return FunderBalance
     */
    public static function none(): array
    {
        return ['billed_cents' => 0, 'paid_cents' => 0, 'remaining_cents' => 0, 'overdue_cents' => 0, 'invoices' => 0];
    }
}
