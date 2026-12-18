<?php

namespace App\Modules\Opco\Sync;

use App\Exceptions\UserFacingHttpException;
use App\Modules\Connectors\Core\ConnectorConfig;
use App\Modules\Connectors\Opco\Data\OpcoDossier as ApiDossier;
use App\Modules\Connectors\Opco\OpcoClient;
use App\Modules\Connectors\Opco\OpcoConnector;
use App\Modules\Connectors\Opco\OpcoDossierState;
use App\Modules\Opco\Billing\OpcoInstalmentBilling;
use App\Modules\Opco\Linking\OpcoLinker;
use App\Modules\Opco\Models\OpcoDossier;
use App\Modules\Opco\OpcoConfigs;
use App\Modules\Opco\Transmission\OpcoSettlements;
use App\Modules\Sessions\Public\FundingUpdates;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * One synchronisation of an OPCO configuration: the dossiers modified since
 * the day before the last run (known ones refreshed, new ones linked when
 * they match one contract, kept « à relier » otherwise), then the expiry of
 * the CFA key. The summary holds counts only, never personal data.
 */
final class OpcoSync
{
    /** States of a new dossier not worth reading: nothing will be invoiced on it. */
    private const CLOSED = [OpcoDossierState::Cancelled->value, OpcoDossierState::Refused->value, OpcoDossierState::Settled->value];

    public function __construct(private readonly OpcoClient $client, private readonly OpcoLinker $linker, private readonly OpcoInstalmentBilling $billing, private readonly OpcoSettlements $settlements) {}

    public function run(ConnectorConfig $c): string
    {
        $connection = OpcoConfigs::connection($c);
        $connection->update(['last_error' => null, 'last_error_at' => null]);
        $since = $connection->dossiers_synced_on === null ? null : CarbonImmutable::parse($connection->dossiers_synced_on)->subDay()->toDateString();
        $read = 0;
        $linked = 0;
        $toLink = 0;
        foreach ($this->client->dossierStates($c, $since) as $row) {
            $read++;
            $known = OpcoDossier::query()->where('connector_config_id', $c->id)->where('numero_interne', $row->numeroInterne)->first();
            if ($known === null && in_array($row->etat, self::CLOSED, true)) {
                continue;
            }
            $api = $this->client->dossier($c, $row->numeroInterne);
            if ($api === null) {
                continue;
            }
            $dossier = $known === null ? OpcoDossierStore::save($c, $api) : $this->refresh($c, $known, $api);
            if ($dossier->funding_id === null && ! in_array($api->etat, self::CLOSED, true)) {
                try {
                    $dossier = $this->linker->autoLink($c, $api) ?? $dossier;
                } catch (ValidationException|UserFacingHttpException $e) {
                    // One refused link never stops the run: the dossier shows why, the others go on.
                    $dossier->update(['last_error' => $e instanceof ValidationException ? (string) (collect($e->errors())->flatten()->first() ?? 'Liaison refusée.') : $e->getMessage()]);
                }
            }
            $dossier->funding_id === null ? $toLink++ : $linked++;
            if ($dossier->funding_id !== null) {
                foreach ($dossier->instalments()->whereNull('auto_drafted_at')->get() as $instalment) {
                    $this->billing->autoDraft($instalment);
                }
            }
        }
        $invoicesSince = $connection->invoices_synced_on === null ? null : CarbonImmutable::parse($connection->invoices_synced_on)->subDay()->toDateString();
        $settled = $this->settlements->apply($c, iterator_to_array($this->client->invoiceStates($c, $invoicesSince), false));
        $siren = OpcoConnector::readsCfaKeyInfoFor($c->connector_key) ? OpcoConnector::siren($c) : null;
        $connection->fill([
            'cfa_key_expires_on' => $siren === null ? $connection->cfa_key_expires_on : $this->client->cfaKeyExpiresOn($c, $siren),
            'dossiers_synced_on' => CarbonImmutable::now('Europe/Paris')->toDateString(),
            'invoices_synced_on' => CarbonImmutable::now('Europe/Paris')->toDateString(),
        ])->save();

        $plural = fn (int $n): string => $n > 1 ? 's' : '';

        $summary = "{$read} dossier{$plural($read)} lu{$plural($read)}, {$linked} relié{$plural($linked)}, {$toLink} à relier";

        return $settled['updated'] === 0 ? $summary : "{$summary} ; {$settled['updated']} facture{$plural($settled['updated'])} suivie{$plural($settled['updated'])}, {$settled['recorded']} règlement{$plural($settled['recorded'])}";
    }

    /**
     * What the OPCO says now of a known dossier: its row and instalments;
     * on a linked dossier engaged, the agreement of the funding (a guard of
     * Sessions refusing becomes the dossier's error, never an exception).
     */
    public function refresh(ConnectorConfig $c, OpcoDossier $d, ?ApiDossier $api = null): OpcoDossier
    {
        $api ??= $this->client->dossier($c, $d->numero_interne);
        if ($api === null) {
            $d->update(['last_error' => 'Dossier introuvable chez l\'OPCO.']);

            return $d;
        }
        $d = OpcoDossierStore::save($c, $api);
        if ($d->funding_id !== null && $api->etat === OpcoDossierState::Committed->value) {
            $changes = ['agreed' => true];
            if ($api->engagementCents !== null && $api->engagementCents > 0) {
                $changes['amount_cents'] = $api->engagementCents;
            }
            try {
                FundingUpdates::apply($d->funding_id, $changes);
            } catch (ValidationException $e) {
                $d->update(['last_error' => collect($e->errors())->flatten()->first() ?? 'Financement non mis à jour.']);
            }
        }

        return $d;
    }
}
