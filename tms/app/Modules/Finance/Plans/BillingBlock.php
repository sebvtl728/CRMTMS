<?php

namespace App\Modules\Finance\Plans;

use App\Modules\Core\Users\User;
use App\Modules\Crm\Public\Fiches;
use App\Modules\Finance\Billing\Dossiers;
use App\Modules\Finance\Invoices\Invoice;
use App\Modules\Finance\Invoices\InvoiceRows;
use App\Modules\Finance\Invoices\Money;
use App\Modules\Finance\Payments\Balances;
use App\Modules\Finance\Permissions;
use App\Modules\Finance\Settings\FinanceSettings;
use App\Modules\Sessions\Public\Billing;

/**
 * The « Facturation » block of the dossier page (registered in
 * Sessions\Public\DossierBlocks): the billing plan, editable by who manages
 * the invoicing of the dossier, its fundings paying directly, what is left
 * to invoice, and its invoices and credit notes (rows). Shown to
 * who reads the invoicing of the dossier (finance.invoices.view and its
 * scope), a dossier in the trash included (read only).
 */
final class BillingBlock
{
    public const COMPONENT = 'finance.billing';

    /**
     * @return array{title: string, empty: string, rows: list<array<string, mixed>>, component: string, props: array<string, mixed>}|null
     */
    public static function for(string $dossierId, User $viewer): ?array
    {
        if (! Billing::allows($viewer, Permissions::VIEW, $dossierId, withTrashed: true)) {
            return null;
        }
        $dossier = Dossiers::one($dossierId);
        if ($dossier === null) {
            return null;
        }
        $starts = array_column($dossier['sessions'], 'starts_on');
        $canManage = ! $dossier['trashed'] && Billing::allows($viewer, Permissions::MANAGE, $dossierId);
        $invoices = Invoice::query()->where('dossier_id', $dossierId)->orderBy('created_at')->orderBy('id')->get();
        $rows = app(InvoiceRows::class);
        $direct = array_values(array_filter($dossier['fundings'], fn (array $f) => $f['pays_directly'] && ! $f['external_billing']));
        // The contractor and the funders paying directly, named in one read per type.
        // Fundings invoiced from a public commitment (Marches M4): shown, never invoiced here.
        $market = array_values(array_filter($dossier['fundings'], fn (array $f) => ($f['market_billed'] ?? null) !== null));
        $parties = [$dossier['contractor'], ...array_map(fn (array $f) => $f['funder'], [...$direct, ...$market])];
        $ids = fn (string $type) => array_values(array_unique(array_map(fn (array $p) => $p['id'], array_filter($parties, fn (array $p) => $p['type'] === $type))));
        $labels = app(Fiches::class)->organisationLabels($ids('organisation')) + app(Fiches::class)->personLabels($ids('person'));
        $label = fn (array $party) => $labels[$party['id']]['label'] ?? '-';
        $funder = fn (array $f) => $label($f['funder']);
        $balances = Balances::of($invoices->pluck('id')->all());
        $left = fn (string $id): string => ! isset($balances[$id]) ? '' : ($balances[$id]['remaining_cents'] <= 0
            ? ($balances[$id]['overpaid'] ? ' · Trop-perçu '.Money::format(-$balances[$id]['remaining_cents']) : ' · Soldée')
            : ' · Reste dû '.Money::format($balances[$id]['remaining_cents']).($balances[$id]['overdue'] ? ' (en retard)' : ''));

        return [
            'title' => 'Facturation',
            'empty' => 'Aucune facture pour ce dossier.',
            'rows' => array_map(fn (array $r) => [
                'id' => $r['id'],
                'title' => $r['title'],
                'subtitle' => $r['recipient'],
                'meta' => Money::format($r['total_ht_cents']).' HT · '.Money::format($r['total_ttc_cents']).' TTC'.$left($r['id']),
                'badge' => $r['status_label'],
                'href' => $r['url'],
            ], $rows->rows($invoices)),
            'component' => self::COMPONENT,
            'props' => [
                'plan' => app(BillingPlans::class)->for($dossierId),
                // What the issued invoices of the dossier have been paid, and what is left (0.9.1); null: none issued.
                'payments' => $balances === [] ? null : [
                    'paid_cents' => array_sum(array_column($balances, 'paid_cents')),
                    'remaining_cents' => array_sum(array_map(fn (array $b) => max(0, $b['remaining_cents']), $balances)),
                    'overdue' => in_array(true, array_column($balances, 'overdue'), true),
                ],
                'organisme_absences' => FinanceSettings::absencesDefault(),
                // No instalment before it (null: no session yet).
                'starts_on' => $starts === [] ? null : min($starts),
                'can_manage' => $canManage,
                'update_url' => route('finance.plans.update', $dossierId, absolute: false),
                // Fundings paying directly, each invoiced on its own.
                'direct_fundings' => array_map(fn (array $f) => [
                    'id' => $f['id'], 'funder' => $funder($f), 'amount_cents' => $f['amount_cents'], 'status' => $f['status'], 'agreement_number' => $f['agreement_number'],
                ], $direct),
                // A dossier invoiced as a whole by a market (its sessions): the mention, nothing billed here.
                'market_dossier' => $dossier['market_billed'] ?? null,
                'market_fundings' => array_map(fn (array $f) => ['id' => $f['id'], 'funder' => $funder($f), 'mention' => $f['market_billed']], $market),
                // What is left to invoice now, read apart (InvoiceController::due).
                'due_url' => $dossier['trashed'] ? null : route('finance.dossiers.due', $dossierId, absolute: false),
                // A draft made by hand, for the contractor or a funder paying directly.
                'create_url' => $canManage ? route('finance.invoices.store', $dossierId, absolute: false) : null,
                'recipients' => [
                    ['value' => Invoice::CONTRACTOR, 'label' => 'Contractant : '.$label($dossier['contractor'])],
                    ...array_map(fn (array $f) => ['value' => 'funding:'.$f['id'], 'label' => 'Financeur : '.$funder($f)], $direct),
                ],
            ],
        ];
    }
}
