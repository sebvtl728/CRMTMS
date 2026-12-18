<?php

namespace App\Modules\Opco\Todo;

use App\Modules\Connectors\Opco\OpcoDossierState;
use App\Modules\Core\Users\User;
use App\Modules\Crm\Public\Fiches;
use App\Modules\Finance\Public\InstalmentInvoices;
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
 * What is left to handle on the OPCO side, within the user's scope, in a
 * number of queries independent of the volume: fundings to link, OPCO
 * dossiers nobody matched (numbers and state only), opened instalments not
 * invoiced, invoices the OPCO did not take, dossiers that ended badly.
 */
final class OpcoWorklist
{
    private const CLOSED = [OpcoDossierState::Cancelled->value, OpcoDossierState::Refused->value, OpcoDossierState::Settled->value];

    public const ENDED = [OpcoDossierState::Refused->value, OpcoDossierState::Cancelled->value, OpcoDossierState::Broken->value];

    /**
     * Fundings of an OPCO with a connector, on a dossier with an
     * apprenticeship contract the user may update, not linked yet.
     *
     * @return list<array{funding_id: string, dossier_id: string, dossier_number: string, apprentice: string, employer: string}>
     */
    public static function fundingsToLink(User $user): array
    {
        $fundings = [];
        foreach (OpcoConfigs::active() as $c) {
            $funder = OpcoConfigs::funderOf($c);
            if ($funder === null) {
                continue;
            }
            foreach (Billing::fundingsOfFunder($funder) as $f) {
                if ($f['status'] !== 'refused') {
                    $fundings[$f['id']] = $f;
                }
            }
        }
        if ($fundings === []) {
            return [];
        }
        $linked = OpcoDossier::query()->whereIn('funding_id', array_keys($fundings))->pluck('funding_id')->map(fn ($id) => (string) $id)->all();
        $fundings = array_diff_key($fundings, array_flip($linked));
        $allowed = array_flip(Paperwork::allowedDossiers($user, OpcoRights::DOSSIERS_UPDATE, array_values(array_unique(array_column($fundings, 'dossier_id')))));
        $contracts = Paperwork::alternanceMany(array_keys($allowed));
        $people = app(Fiches::class)->personLabels(array_values(array_filter(array_map(fn (array $k) => $k['apprentice_person_id'] ?? null, $contracts), 'is_string')));
        $employers = app(Fiches::class)->organisationLabels(array_values(array_filter(array_map(fn (array $k) => $k['employer_organisation_id'] ?? null, $contracts), 'is_string')));
        $rows = [];
        foreach ($fundings as $f) {
            $contract = $contracts[$f['dossier_id']] ?? null;
            if ($contract === null) {
                continue;
            }
            $rows[] = [
                'funding_id' => $f['id'],
                'dossier_id' => $f['dossier_id'],
                'dossier_number' => $f['dossier_number'],
                'apprentice' => $people[(string) ($contract['apprentice_person_id'] ?? '')]['label'] ?? '',
                'employer' => $employers[(string) ($contract['employer_organisation_id'] ?? '')]['label'] ?? '',
            ];
        }

        return $rows;
    }

    /**
     * OPCO dossiers of the active configurations matched to no funding (not closed).
     *
     * @return list<array{id: string, connector: string, numero_externe: ?string, numero_deca: ?string, etat_label: string}>
     */
    public static function unknownDossiers(): array
    {
        $configs = array_map(fn ($c) => $c->id, OpcoConfigs::active());

        return OpcoDossier::query()->whereIn('connector_config_id', $configs)->whereNull('funding_id')->whereNotIn('etat', self::CLOSED)
            ->orderBy('connector_key')->orderBy('numero_externe')->get()
            ->map(function (OpcoDossier $d): array {
                $class = OpcoConfigs::connectorClass($d->connector_key);

                return ['id' => $d->id, 'connector' => $class === null ? $d->connector_key : $class::label(), 'numero_externe' => $d->numero_externe,
                    'numero_deca' => $d->numero_deca, 'etat_label' => OpcoDossierState::labelOf($d->etat)];
            })->values()->all();
    }

    /**
     * The linked OPCO dossiers of dossiers $permission reaches.
     *
     * @return Collection<int, OpcoDossier>
     */
    public static function linked(User $user, string $permission)
    {
        $all = OpcoDossier::query()->whereNotNull('funding_id')->whereNotNull('dossier_id')->get();
        $allowed = array_flip(Paperwork::allowedDossiers($user, $permission, $all->pluck('dossier_id')->unique()->values()->all()));

        return $all->filter(fn (OpcoDossier $d) => isset($allowed[(string) $d->dossier_id]))->values();
    }

    /**
     * Opened instalments not invoiced yet.
     *
     * @return list<array{id: string, dossier_id: string, dossier_number: string, numero: int, opens_on: ?string, total_cents: int}>
     */
    public static function openInstalments(User $user): array
    {
        $dossiers = self::linked($user, OpcoRights::INVOICES_MANAGE)->keyBy('id');
        if ($dossiers->isEmpty()) {
            return [];
        }
        $switch = collect(OpcoConfigs::active())->mapWithKeys(fn ($c) => [$c->id => is_string($c->settings['switch_on'] ?? null) ? $c->settings['switch_on'] : '9999-12-31'])->all();
        $instalments = OpcoInstalment::query()->whereIn('opco_dossier_id', $dossiers->keys()->all())->orderBy('opens_on')->get();
        $invoiced = InstalmentInvoices::invoiced($dossiers->pluck('funding_id')->map(fn ($id) => (string) $id)->values()->all());
        $numbers = Billing::numbers($dossiers->pluck('dossier_id')->map(fn ($id) => (string) $id)->values()->all());
        $today = CarbonImmutable::now('Europe/Paris')->toDateString();
        $rows = [];
        foreach ($instalments as $i) {
            $d = $dossiers->get($i->opco_dossier_id);
            if ($d === null || ! isset($switch[$d->connector_config_id])) {
                continue;
            }
            $piece = $invoiced[(string) $d->funding_id][OpcoInstalment::draftKey($d->id, $i->numero)] ?? null;
            $status = InstalmentStatus::of(['opens_on' => $i->opens_on?->toDateString(), 'paid_cents' => $i->paid_cents, 'pending_cents' => $i->pending_cents,
                'portal_billed_at' => $i->portal_billed_at], $switch[$d->connector_config_id], $today, $piece, null);
            if ($status === InstalmentStatus::OPEN) {
                $rows[] = ['id' => $i->id, 'dossier_id' => (string) $d->dossier_id, 'dossier_number' => $numbers[(string) $d->dossier_id]['number'] ?? '',
                    'numero' => $i->numero, 'opens_on' => $i->opens_on?->toDateString(), 'total_cents' => $i->total_cents];
            }
        }

        return $rows;
    }

    /** Transmissions failed, blocked, refused or chased by the OPCO, or paid with a gap. */
    public static function invoiceIssues(User $user): int
    {
        $dossiers = self::linked($user, OpcoRights::INVOICES_MANAGE)->keyBy('id');
        if ($dossiers->isEmpty()) {
            return 0;
        }
        $transmissions = OpcoInvoiceTransmission::query()->whereIn('opco_dossier_id', $dossiers->keys()->all())->get();
        $invoiced = InstalmentInvoices::invoiced($dossiers->pluck('funding_id')->map(fn ($id) => (string) $id)->values()->all());

        return $transmissions->filter(function (OpcoInvoiceTransmission $t) use ($dossiers, $invoiced): bool {
            $d = $dossiers->get($t->opco_dossier_id);
            $piece = $d === null ? null : ($invoiced[(string) $d->funding_id][OpcoInstalment::draftKey($d->id, $t->instalment_numero)] ?? null);

            return $t->status === OpcoInvoiceTransmission::FAILED || $t->isStuck()
                || in_array($t->etat, ['BLOQUE', 'REFUSE', 'RELANCE'], true)
                || ($t->etat === 'REGLE' && $t->payment_id === null)
                || ($t->paid_cents !== null && $piece !== null && $t->paid_cents !== $piece['total_ttc_cents']);
        })->count();
    }

    public static function dossierIssues(User $user): int
    {
        return self::linked($user, OpcoRights::DOSSIERS_VIEW)->filter(fn (OpcoDossier $d) => in_array($d->etat, self::ENDED, true))->count();
    }

    /** Configurations whose CFA key ends within 30 days, or whose last run failed. */
    public static function configurationIssues(): int
    {
        $limit = CarbonImmutable::now('Europe/Paris')->addDays(30)->toDateString();
        $n = 0;
        foreach (OpcoConfigs::active() as $c) {
            $connection = OpcoConfigs::connection($c);
            if ($connection->last_error !== null || ($connection->cfa_key_expires_on !== null && $connection->cfa_key_expires_on->toDateString() <= $limit)) {
                $n++;
            }
        }

        return $n;
    }
}
