<?php

namespace App\Modules\Opco\Blocks;

use App\Modules\Connectors\Core\ConnectorConfig;
use App\Modules\Connectors\Opco\OpcoDossierState;
use App\Modules\Connectors\Opco\OpcoInvoiceState;
use App\Modules\Core\Users\User;
use App\Modules\Crm\Public\Fiches;
use App\Modules\Finance\Public\InstalmentInvoices;
use App\Modules\Opco\Alerts\OpcoAlerts;
use App\Modules\Opco\Billing\InstalmentStatus;
use App\Modules\Opco\Models\OpcoDossier;
use App\Modules\Opco\Models\OpcoInstalment;
use App\Modules\Opco\Models\OpcoInvoiceTransmission;
use App\Modules\Opco\OpcoConfigs;
use App\Modules\Opco\OpcoRights;
use App\Modules\Sessions\Public\Billing;
use App\Modules\Sessions\Public\Paperwork;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * The « OPCO » block of a dossier: each funding of an OPCO with a
 * connector, its OPCO dossier (state, commitment, instalments, transmitted
 * invoices, alerts) or the way to link it. A fixed number of queries
 * whatever the instalments and transmissions.
 */
final class OpcoDossierBlock
{
    /** @return array{title: string, empty: string, rows: list<array<string, mixed>>, component: string, props: array<string, mixed>}|null */
    public static function for(string $dossierId, User $viewer): ?array
    {
        if (! Paperwork::allows($viewer, OpcoRights::DOSSIERS_VIEW, $dossierId)) {
            return null;
        }
        $configs = OpcoConfigs::active();
        if ($configs === []) {
            return null;
        }
        $dossier = Billing::dossier($dossierId);
        if ($dossier === null) {
            return null;
        }
        $byFunder = [];
        foreach ($configs as $c) {
            $funder = OpcoConfigs::funderOf($c);
            if ($funder !== null && ($c->company_id === null || $c->company_id === $dossier['company_id'])) {
                $byFunder[$funder] ??= $c;
            }
        }
        $linked = OpcoDossier::query()->where('dossier_id', $dossierId)->whereNotNull('funding_id')->get()->keyBy('funding_id');
        $fundings = array_values(array_filter($dossier['fundings'], fn (array $f) => $linked->has($f['id'])
            || ($f['funder']['type'] === 'organisation' && isset($byFunder[(string) $f['funder']['id']]))));
        if ($fundings === []) {
            return null;
        }
        $configsById = collect($configs)->keyBy('id');
        $labels = app(Fiches::class)->organisationLabels(array_values(array_filter(array_map(fn (array $f) => $f['funder']['id'], $fundings))));
        $instalments = OpcoInstalment::query()->whereIn('opco_dossier_id', $linked->pluck('id')->all())->orderBy('numero')->get()->groupBy('opco_dossier_id');
        $transmissions = OpcoInvoiceTransmission::query()->whereIn('opco_dossier_id', $linked->pluck('id')->all())->orderBy('created_at')->get();
        $byInvoice = $transmissions->keyBy('invoice_id');
        $invoiced = InstalmentInvoices::invoiced(array_map(fn (array $f) => (string) $f['id'], $fundings));
        $alerts = OpcoAlerts::for($linked->pluck('id')->all());
        $today = CarbonImmutable::now('Europe/Paris')->toDateString();

        return [
            'title' => 'OPCO',
            'empty' => '',
            'rows' => [],
            'component' => 'opco.dossier',
            'props' => [
                'dossier_id' => $dossierId,
                'fundings' => array_map(function (array $f) use ($linked, $labels, $instalments, $transmissions, $byInvoice, $invoiced, $alerts, $today, $configsById): array {
                    $d = $linked->get($f['id']);
                    $pieces = $invoiced[$f['id']] ?? [];
                    $config = $d === null ? null : $configsById->get($d->connector_config_id);

                    return [
                        'funding_id' => $f['id'],
                        'funder' => $labels[(string) $f['funder']['id']]['label'] ?? '',
                        'linked' => $d === null ? null : self::linked($d, $config),
                        'instalments' => $d === null ? [] : $instalments->get($d->id, collect())->map(fn (OpcoInstalment $i) => self::instalment($d, $i, $pieces, $byInvoice, $config, $today))->values()->all(),
                        'transmissions' => $d === null ? [] : $transmissions->where('opco_dossier_id', $d->id)->map(fn (OpcoInvoiceTransmission $t) => [
                            'id' => $t->id,
                            'invoice_number' => $pieces[OpcoInstalment::draftKey($d->id, $t->instalment_numero)]['number'] ?? null,
                            'status' => $t->status,
                            'stuck' => $t->isStuck(),
                            'etat_label' => $t->etat === null ? null : OpcoInvoiceState::labelOf($t->etat),
                            'paid_on' => $t->paid_on?->toDateString(),
                            'paid_cents' => $t->paid_cents,
                            'opco_comment' => $t->opco_comment,
                            'error' => $t->error,
                        ])->values()->all(),
                        'alerts' => $d === null ? [] : ($alerts[$d->id] ?? []),
                    ];
                }, $fundings),
                'can_update' => Paperwork::allows($viewer, OpcoRights::DOSSIERS_UPDATE, $dossierId),
                'can_bill' => Paperwork::allows($viewer, OpcoRights::INVOICES_MANAGE, $dossierId),
            ],
        ];
    }

    /** @return array<string, mixed> */
    private static function linked(OpcoDossier $d, ?ConnectorConfig $config): array
    {
        $class = OpcoConfigs::connectorClass($d->connector_key);

        return [
            'id' => $d->id,
            'connector_label' => $class === null ? $d->connector_key : $class::label(),
            'numero_externe' => $d->numero_externe,
            'numero_deca' => $d->numero_deca,
            'etat' => $d->etat,
            'etat_label' => OpcoDossierState::labelOf($d->etat),
            'engagement_cents' => $d->engagement_cents,
            'annex_fees' => $d->annex_fees ?? [],
            'synced_at' => $d->synced_at?->toIso8601String(),
            'last_error' => $d->last_error,
            'enabled' => $config !== null,
        ];
    }

    /**
     * @param  array<string, array{invoice_id: string, status: string, number: ?string, net_ht_cents: int, total_ttc_cents: int}>  $pieces
     * @param  Collection<string, OpcoInvoiceTransmission>  $byInvoice
     * @return array<string, mixed>
     */
    private static function instalment(OpcoDossier $d, OpcoInstalment $i, array $pieces, $byInvoice, ?ConnectorConfig $config, string $today): array
    {
        $piece = $pieces[OpcoInstalment::draftKey($d->id, $i->numero)] ?? null;
        $t = $piece === null ? null : $byInvoice->get($piece['invoice_id']);
        $switchOn = $config?->settings['switch_on'] ?? null;
        $status = InstalmentStatus::of(
            ['opens_on' => $i->opens_on?->toDateString(), 'paid_cents' => $i->paid_cents, 'pending_cents' => $i->pending_cents, 'portal_billed_at' => $i->portal_billed_at],
            is_string($switchOn) && $switchOn !== '' ? $switchOn : '9999-12-31', $today, $piece,
            $t === null ? null : ['status' => $t->status, 'etat' => $t->etat],
        );

        return [
            'id' => $i->id,
            'numero' => $i->numero,
            'opens_on' => $i->opens_on?->toDateString(),
            'starts_on' => $i->starts_on?->toDateString(),
            'ends_on' => $i->ends_on?->toDateString(),
            'total_cents' => $i->total_cents,
            'status' => $status,
            'status_label' => InstalmentStatus::labels()[$status],
            'invoice' => $piece === null ? null : ['id' => $piece['invoice_id'], 'number' => $piece['number'], 'url' => '/finance/invoices/'.$piece['invoice_id']],
        ];
    }
}
