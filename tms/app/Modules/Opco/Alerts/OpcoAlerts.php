<?php

namespace App\Modules\Opco\Alerts;

use App\Modules\Connectors\Opco\OpcoDossierState;
use App\Modules\Finance\Public\InstalmentInvoices;
use App\Modules\Opco\Models\OpcoDossier;
use App\Modules\Opco\Models\OpcoInstalment;
use App\Modules\Opco\Models\OpcoInvoiceTransmission;
use App\Modules\Opco\Transmission\OpcoTransmissions;
use App\Modules\Sessions\Public\Billing;

/**
 * What needs a look on linked OPCO dossiers, in French, read in a fixed
 * number of queries: price ≠ commitment, an instalment changed after its
 * invoice, a settlement gap, a dossier refused, cancelled or broken, a
 * credit note to report on the portal, an invoice the OPCO blocked.
 */
final class OpcoAlerts
{
    private const ENDED = [
        OpcoDossierState::Refused->value => 'refusé',
        OpcoDossierState::Cancelled->value => 'annulé',
        OpcoDossierState::Broken->value => 'rompu',
    ];

    private const INVOICE_STATES = ['BLOQUE' => 'bloquée', 'REFUSE' => 'refusée', 'RELANCE' => 'relancée'];

    /**
     * @param  list<string>  $opcoDossierIds
     * @return array<string, list<string>> opco dossier id => alerts
     */
    public static function for(array $opcoDossierIds): array
    {
        if ($opcoDossierIds === []) {
            return [];
        }
        $dossiers = OpcoDossier::query()->whereKey($opcoDossierIds)->whereNotNull('funding_id')->get();
        $instalments = OpcoInstalment::query()->whereIn('opco_dossier_id', $dossiers->pluck('id')->all())->get()->groupBy('opco_dossier_id');
        $transmissions = OpcoInvoiceTransmission::query()->whereIn('opco_dossier_id', $dossiers->pluck('id')->all())->get()->groupBy('opco_dossier_id');
        $invoiced = InstalmentInvoices::invoiced($dossiers->pluck('funding_id')->filter()->values()->all());
        $prices = array_map(fn (array $d) => (int) $d['price_cents'], Billing::dossiers($dossiers->pluck('dossier_id')->filter()->unique()->values()->all()));
        $alerts = [];
        foreach ($dossiers as $d) {
            $list = [];
            $price = $prices[(string) $d->dossier_id] ?? null;
            if ($price !== null && $d->engagement_cents !== null && $d->engagement_cents > 0 && $price !== $d->engagement_cents) {
                $list[] = 'Prix du dossier ≠ prise en charge OPCO ('.self::euros($price).' / '.self::euros($d->engagement_cents).')';
            }
            if (isset(self::ENDED[$d->etat])) {
                $list[] = 'Dossier OPCO '.self::ENDED[$d->etat];
            }
            $pieces = $invoiced[(string) $d->funding_id] ?? [];
            foreach ($instalments->get($d->id, collect()) as $i) {
                $piece = $pieces[OpcoInstalment::draftKey($d->id, $i->numero)] ?? null;
                if ($piece !== null && $piece['status'] !== 'draft' && $piece['net_ht_cents'] > 0 && $piece['total_ttc_cents'] !== $i->total_cents) {
                    $list[] = "Le montant de l'échéance n° {$i->numero} a changé à l'OPCO après sa facturation";
                }
            }
            foreach ($transmissions->get($d->id, collect()) as $t) {
                $piece = $pieces[OpcoInstalment::draftKey($d->id, $t->instalment_numero)] ?? null;
                $number = $piece['number'] ?? '';
                if ($t->paid_cents !== null && $piece !== null && $t->paid_cents !== $piece['total_ttc_cents']) {
                    $list[] = "Écart de règlement sur la facture {$number} : ".self::euros($t->paid_cents).' reçus pour '.self::euros($piece['total_ttc_cents']);
                }
                if ($t->etat === 'REGLE' && $t->payment_id === null) {
                    $list[] = "Règlement de la facture {$number} non enregistré : vérifiez le virement {$t->reference_virement} dans Finance";
                }
                if ($t->opco_comment === OpcoTransmissions::CREDIT_NOTE) {
                    $list[] = 'Avoir émis sur une facture transmise : régularisez sur le portail de l\'OPCO';
                } elseif (isset(self::INVOICE_STATES[(string) $t->etat])) {
                    $list[] = "Facture {$number} ".self::INVOICE_STATES[(string) $t->etat].' par l\'OPCO'.($t->opco_comment !== null ? " : {$t->opco_comment}" : '');
                }
            }
            $alerts[$d->id] = $list;
        }

        return $alerts;
    }

    /** « 1 000,00 € », from whole cents. */
    public static function euros(int $cents): string
    {
        $sign = $cents < 0 ? '-' : '';
        $cents = abs($cents);

        return $sign.number_format(intdiv($cents, 100), 0, ',', ' ').','.str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT).' €';
    }
}
