<?php

namespace App\Modules\Finance\Public;

use App\Modules\Finance\Invoices\Money;
use App\Modules\Finance\Payments\Balances;
use App\Modules\Finance\Payments\Payment;
use App\Modules\Finance\Payments\Payments;
use Illuminate\Validation\ValidationException;

/**
 * Payments recorded by a synchronisation (a transfer an OPCO reports),
 * without author: never twice the same transfer (same payer, company and
 * reference: a payment typed by hand first wins), each allocation capped at
 * what is left of its invoice, the rest of the amount left unallocated.
 */
final class AutomaticPayments
{
    public function __construct(private readonly Payments $payments) {}

    /**
     * @param  array{payer_organisation_id: string, company_id: string, received_on: string, amount_cents: int, method_id: string, reference: string, allocations: list<array{invoice_id: string, amount_cents: int}>}  $data
     * @return array{id: string, created: bool, allocated_cents: int}
     *
     * @throws ValidationException
     */
    public function record(array $data, string $source): array
    {
        $reference = mb_substr(trim($data['reference']), 0, 100);
        $existing = $reference === '' ? null : Payment::query()->where('payer_type', 'organisation')->where('payer_id', $data['payer_organisation_id'])
            ->where('company_id', $data['company_id'])->where('reference', $reference)->first();
        if ($existing !== null) {
            return ['id' => $existing->id, 'created' => false, 'allocated_cents' => (int) $existing->allocations()->sum('amount_cents')];
        }
        $balances = Balances::of(array_column($data['allocations'], 'invoice_id'));
        $allocations = [];
        $allocated = 0;
        foreach ($data['allocations'] as $a) {
            $left = (int) ($balances[$a['invoice_id']]['remaining_cents'] ?? 0);
            $cents = min($a['amount_cents'], $left, $data['amount_cents'] - $allocated);
            if ($cents > 0) {
                $allocations[] = ['invoice_id' => $a['invoice_id'], 'amount' => Money::input($cents)];
                $allocated += $cents;
            }
        }
        $payment = $this->payments->record(null, [
            'payer_type' => 'organisation', 'payer_id' => $data['payer_organisation_id'], 'company_id' => $data['company_id'],
            'received_on' => $data['received_on'], 'amount' => Money::input($data['amount_cents']), 'method_id' => $data['method_id'],
            'reference' => $reference === '' ? null : $reference, 'notes' => null, 'allocations' => $allocations,
        ], $source);

        return ['id' => $payment->id, 'created' => true, 'allocated_cents' => $allocated];
    }
}
