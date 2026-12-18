<?php

namespace App\Modules\Opco\Sync;

use App\Modules\Connectors\Core\ConnectorConfig;
use App\Modules\Connectors\Opco\Data\OpcoDossier as ApiDossier;
use App\Modules\Finance\Public\InstalmentInvoices;
use App\Modules\Opco\Models\OpcoDossier;
use App\Modules\Opco\Models\OpcoInstalment;
use Carbon\CarbonImmutable;

/**
 * Writes what the OPCO tells of a dossier: its row (by configuration and
 * OPCO number) and its instalments (by number). Never the apprentice's
 * identity.
 */
final class OpcoDossierStore
{
    /** @param  array{funding_id?: ?string, dossier_id?: ?string, linked_by?: ?string}  $link */
    public static function save(ConnectorConfig $c, ApiDossier $api, array $link = []): OpcoDossier
    {
        $dossier = OpcoDossier::query()->firstOrNew(['connector_config_id' => $c->id, 'numero_interne' => $api->numeroInterne]);
        $dossier->fill([
            'connector_key' => $c->connector_key,
            'numero_externe' => $api->numeroExterne ?? $dossier->numero_externe,
            'numero_deca' => $api->numeroDeca ?? $dossier->numero_deca,
            'etat' => $api->etat !== '' ? $api->etat : ($dossier->etat ?? 'TRANSMIS'),
            'engagement_cents' => $api->engagementCents ?? $dossier->engagement_cents,
            'annex_fees' => $api->annexFees,
            'synced_at' => CarbonImmutable::now(),
            'last_error' => null,
            ...$link,
        ])->save();
        self::instalments($dossier, $api);

        return $dossier;
    }

    /**
     * The instalments as the OPCO gives them now: upserted by number (what
     * the user marked and the automatic draft kept), those gone removed
     * unless Finance already has an invoice (draft or issued) for them.
     */
    private static function instalments(OpcoDossier $dossier, ApiDossier $api): void
    {
        $numbers = [];
        foreach ($api->instalments as $e) {
            $numbers[] = $e->numero;
            OpcoInstalment::query()->updateOrCreate(['opco_dossier_id' => $dossier->id, 'numero' => $e->numero], [
                'codification' => $e->codification, 'opens_on' => $e->opensOn, 'starts_on' => $e->startsOn, 'ends_on' => $e->endsOn,
                'siret_cfa' => $e->siretCfa, 'total_cents' => $e->totalCents, 'pedagogy_cents' => $e->pedagogyCents, 'rqth_cents' => $e->rqthCents,
                'paid_cents' => $e->paidCents, 'pending_cents' => $e->pendingCents,
            ]);
        }
        $gone = OpcoInstalment::query()->where('opco_dossier_id', $dossier->id)->whereNotIn('numero', $numbers)->get();
        if ($gone->isEmpty()) {
            return;
        }
        $invoiced = $dossier->funding_id === null ? [] : (InstalmentInvoices::invoiced([$dossier->funding_id])[$dossier->funding_id] ?? []);
        foreach ($gone as $instalment) {
            if (! isset($invoiced[OpcoInstalment::draftKey($dossier->id, $instalment->numero)])) {
                $instalment->delete();
            }
        }
    }
}
