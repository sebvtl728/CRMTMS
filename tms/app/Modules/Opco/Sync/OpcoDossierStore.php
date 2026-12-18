<?php

namespace App\Modules\Opco\Sync;

use App\Modules\Connectors\Core\ConnectorConfig;
use App\Modules\Connectors\Opco\Data\OpcoDossier as ApiDossier;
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
        foreach ($api->instalments as $e) {
            OpcoInstalment::query()->updateOrCreate(['opco_dossier_id' => $dossier->id, 'numero' => $e->numero], [
                'codification' => $e->codification, 'opens_on' => $e->opensOn, 'starts_on' => $e->startsOn, 'ends_on' => $e->endsOn,
                'siret_cfa' => $e->siretCfa, 'total_cents' => $e->totalCents, 'pedagogy_cents' => $e->pedagogyCents, 'rqth_cents' => $e->rqthCents,
                'paid_cents' => $e->paidCents, 'pending_cents' => $e->pendingCents,
            ]);
        }

        return $dossier;
    }
}
