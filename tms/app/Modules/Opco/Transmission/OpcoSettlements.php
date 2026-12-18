<?php

namespace App\Modules\Opco\Transmission;

use App\Modules\Connectors\Core\ConnectorConfig;
use App\Modules\Connectors\Opco\Data\InvoiceStateRow;
use App\Modules\Finance\Public\AutomaticPayments;
use App\Modules\Finance\Public\InstalmentInvoices;
use App\Modules\Opco\Models\OpcoDossier;
use App\Modules\Opco\Models\OpcoInvoiceTransmission;
use App\Modules\Opco\OpcoConfigs;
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
     * @param  list<InvoiceStateRow>  $rows
     * @return array{updated: int, payments: int}
     */
    public function apply(ConnectorConfig $c, array $rows): array
    {
        $dossierIds = OpcoDossier::query()->where('connector_config_id', $c->id)->pluck('id')->all();
        $transmissions = OpcoInvoiceTransmission::query()->whereIn('opco_dossier_id', $dossierIds)->where('status', OpcoInvoiceTransmission::SENT)->get();
        $frozen = [];
        foreach ($transmissions as $t) {
            $invoice = InstalmentInvoices::frozen($t->invoice_id);
            if ($invoice !== null) {
                $frozen[$invoice['number']] = ['transmission' => $t, 'invoice' => $invoice];
            }
        }
        $updated = 0;
        $transfers = [];
        foreach ($rows as $row) {
            $match = $frozen[$row->referenceFactureCfa] ?? null;
            if ($match === null) {
                continue;
            }
            $t = $match['transmission'];
            $t->fill(['etat' => $row->etat, 'opco_comment' => $row->comment ?? $t->opco_comment, 'reference_virement' => $row->referenceVirement ?? $t->reference_virement,
                'paid_on' => $row->paidOn ?? $t->paid_on])->save();
            $updated++;
            if ($row->etat === 'REGLE' && $row->referenceVirement !== null && $row->paidOn !== null && $t->payment_id === null) {
                $key = $match['invoice']['recipient_id'].'|'.$match['invoice']['company_id'].'|'.$row->referenceVirement;
                $transfers[$key][] = ['transmission' => $t, 'invoice' => $match['invoice'], 'row' => $row];
            }
        }

        return ['updated' => $updated, 'payments' => $this->record($c, $transfers)];
    }

    /**
     * @param  array<string, list<array{transmission: OpcoInvoiceTransmission, invoice: array{id: string, recipient_id: string, company_id: string}, row: InvoiceStateRow}>>  $transfers
     */
    private function record(ConnectorConfig $c, array $transfers): int
    {
        if ($transfers === []) {
            return 0;
        }
        $method = $c->settings['payment_method_id'] ?? null;
        if (! is_string($method) || ! Str::isUuid($method)) {
            OpcoConfigs::connection($c)->update(['last_error' => self::NO_METHOD, 'last_error_at' => now()]);

            return 0;
        }
        $created = 0;
        foreach ($transfers as $items) {
            $first = $items[0];
            try {
                $payment = $this->payments->record([
                    'payer_organisation_id' => $first['invoice']['recipient_id'],
                    'company_id' => $first['invoice']['company_id'],
                    'received_on' => (string) $first['row']->paidOn,
                    'amount_cents' => array_sum(array_map(fn (array $i) => $i['row']->amountCents, $items)),
                    'method_id' => $method,
                    'reference' => (string) $first['row']->referenceVirement,
                    'allocations' => array_map(fn (array $i) => ['invoice_id' => $i['invoice']['id'], 'amount_cents' => $i['row']->amountCents], $items),
                ], self::SOURCE);
            } catch (ValidationException $e) {
                OpcoConfigs::connection($c)->update(['last_error' => 'Virement '.$first['row']->referenceVirement.' : '.(collect($e->errors())->flatten()->first() ?? 'règlement refusé.'), 'last_error_at' => now()]);

                continue;
            }
            $created += $payment['created'] ? 1 : 0;
            foreach ($items as $i) {
                $i['transmission']->update(['payment_id' => $payment['id'], 'paid_cents' => $i['row']->amountCents]);
            }
        }

        return $created;
    }
}
