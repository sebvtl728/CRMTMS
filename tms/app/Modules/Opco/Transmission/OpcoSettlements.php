<?php

namespace App\Modules\Opco\Transmission;

use App\Modules\Connectors\Core\ConnectorConfig;
use App\Modules\Connectors\Opco\Data\InvoiceStateRow;
use App\Modules\Finance\Public\AutomaticPayments;
use App\Modules\Finance\Public\InstalmentInvoices;
use App\Modules\Opco\Models\OpcoDossier;
use App\Modules\Opco\Models\OpcoInvoiceTransmission;
use App\Modules\Opco\OpcoConfigs;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * What the OPCO says of the invoices it received (GET /v2/factures/etats):
 * their state, comment and transfer; one payment per transfer (several
 * invoices settled together), for the amount the OPCO reports, through
 * Finance\Public\AutomaticPayments (never twice the same transfer).
 */
final class OpcoSettlements
{
    public const SOURCE = 'Synchronisation OPCO';

    public const NO_METHOD = 'Choisissez le mode de règlement des virements dans le connecteur.';

    public function __construct(private readonly AutomaticPayments $payments) {}

    /**
     * The invoice states of a run, matched by the OPCO's own invoice number
     * (our numbers are unique per company only); then every transfer still
     * to record, this run's and the earlier ones that could not be.
     *
     * @param  list<InvoiceStateRow>  $rows
     * @return array{updated: int, recorded: int}
     */
    public function apply(ConnectorConfig $c, array $rows): array
    {
        $transmissions = $this->sent($c)->filter(fn (OpcoInvoiceTransmission $t) => $t->numero_interne_facture !== null)->keyBy('numero_interne_facture');
        $updated = 0;
        foreach ($rows as $row) {
            $t = $transmissions->get($row->numeroInterneFacture);
            if ($t === null) {
                continue;
            }
            $t->fill(['etat' => $row->etat, 'opco_comment' => $row->comment ?? $t->opco_comment, 'reference_virement' => $row->referenceVirement ?? $t->reference_virement,
                'paid_on' => $row->paidOn ?? $t->paid_on, 'paid_cents' => $row->etat === 'REGLE' && $t->payment_id === null ? $row->amountCents : $t->paid_cents])->save();
            $updated++;
        }

        return ['updated' => $updated, 'recorded' => $this->record($c)];
    }

    /** Whether a transfer the OPCO reported is not recorded as a payment yet. */
    public function unrecorded(ConnectorConfig $c): bool
    {
        return $this->toRecord($c)->isNotEmpty();
    }

    /** @return Collection<int, OpcoInvoiceTransmission> */
    private function sent(ConnectorConfig $c): Collection
    {
        $dossierIds = OpcoDossier::query()->where('connector_config_id', $c->id)->pluck('id')->all();

        return OpcoInvoiceTransmission::query()->whereIn('opco_dossier_id', $dossierIds)->where('status', OpcoInvoiceTransmission::SENT)->get();
    }

    /** @return Collection<int, OpcoInvoiceTransmission> */
    private function toRecord(ConnectorConfig $c): Collection
    {
        return $this->sent($c)->filter(fn (OpcoInvoiceTransmission $t) => $t->etat === 'REGLE' && $t->payment_id === null
            && $t->reference_virement !== null && $t->paid_on !== null && $t->paid_cents !== null)->values();
    }

    /** Records each transfer to record: one payment by payer, company and transfer reference. */
    private function record(ConnectorConfig $c): int
    {
        $pending = $this->toRecord($c);
        if ($pending->isEmpty()) {
            return 0;
        }
        $method = $c->settings['payment_method_id'] ?? null;
        if (! is_string($method) || ! Str::isUuid($method)) {
            OpcoConfigs::connection($c)->update(['last_error' => self::NO_METHOD, 'last_error_at' => now()]);

            return 0;
        }
        $transfers = [];
        foreach ($pending as $t) {
            $invoice = InstalmentInvoices::frozen($t->invoice_id);
            if ($invoice !== null) {
                $transfers[$invoice['recipient_id'].'|'.$invoice['company_id'].'|'.$t->reference_virement][] = ['transmission' => $t, 'invoice' => $invoice];
            }
        }
        $created = 0;
        foreach ($transfers as $items) {
            $first = $items[0];
            $reference = (string) $first['transmission']->reference_virement;
            // Invoices of this transfer already recorded by this synchronisation: the payment is ours, it grows to the whole transfer.
            $earlier = OpcoInvoiceTransmission::query()->where('reference_virement', $reference)->whereNotNull('payment_id')
                ->whereIn('opco_dossier_id', OpcoDossier::query()->where('connector_config_id', $c->id)->select('id'))->sum('paid_cents');
            try {
                $payment = $this->payments->record([
                    'payer_organisation_id' => $first['invoice']['recipient_id'],
                    'company_id' => $first['invoice']['company_id'],
                    'received_on' => (string) $first['transmission']->paid_on?->toDateString(),
                    'amount_cents' => (int) $earlier + array_sum(array_map(fn (array $i) => (int) $i['transmission']->paid_cents, $items)),
                    'method_id' => $method,
                    'reference' => $reference,
                    'allocations' => array_map(fn (array $i) => ['invoice_id' => $i['invoice']['id'], 'amount_cents' => (int) $i['transmission']->paid_cents], $items),
                ], self::SOURCE, grow: (int) $earlier > 0);
            } catch (ValidationException $e) {
                OpcoConfigs::connection($c)->update(['last_error' => 'Virement '.$reference.' : '.(collect($e->errors())->flatten()->first() ?? 'règlement refusé.'), 'last_error_at' => now()]);

                continue;
            }
            $created += $payment['created'] ? 1 : 0;
            foreach ($items as $i) {
                if (($payment['allocated'][$i['invoice']['id']] ?? 0) > 0) {
                    $i['transmission']->update(['payment_id' => $payment['id']]);
                }
            }
        }

        return $created;
    }
}
