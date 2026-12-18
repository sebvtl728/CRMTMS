<?php

namespace App\Modules\Opco\Linking;

use App\Exceptions\UserFacingHttpException;
use App\Modules\Connectors\Core\ConnectorConfig;
use App\Modules\Connectors\Opco\Data\OpcoDossier as ApiDossier;
use App\Modules\Connectors\Opco\OpcoClient;
use App\Modules\Connectors\Opco\OpcoDossierState;
use App\Modules\Connectors\Opco\OpcoFailed;
use App\Modules\Connectors\Opco\OpcoRetryLater;
use App\Modules\Core\Users\User;
use App\Modules\Finance\Public\CommitmentInvoices;
use App\Modules\Opco\Models\OpcoDossier;
use App\Modules\Opco\Models\OpcoInvoiceTransmission;
use App\Modules\Opco\OpcoConfigs;
use App\Modules\Opco\OpcoRights;
use App\Modules\Opco\Sync\OpcoDossierStore;
use App\Modules\Sessions\Public\Billing;
use App\Modules\Sessions\Public\FundingUpdates;
use App\Modules\Sessions\Public\Paperwork;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Links a funding of an apprenticeship contract to its dossier at the OPCO
 * (automatically by the synchronisation, or by hand with the dossier number
 * and the DECA number), which records the OPCO's agreement on the funding;
 * unlinks it until an invoice was transmitted.
 */
final class OpcoLinker
{
    public const ALREADY_INVOICED = 'Ce financement a déjà une facture : faites un avoir avant de le relier à l\'OPCO.';

    public const NOT_FOUND = 'Dossier OPCO introuvable : vérifiez le numéro et le numéro DECA.';

    public const NO_CONNECTOR = 'Aucun connecteur OPCO actif pour le financeur de ce financement.';

    public const TRANSMITTED = 'Une facture a déjà été transmise à l\'OPCO pour ce dossier : impossible de le délier.';

    public function __construct(private readonly OpcoClient $client, private readonly OpcoCandidates $candidates) {}

    /** The synchronisation: links the dossier to the only contract it matches, null otherwise (left « à relier »). */
    public function autoLink(ConnectorConfig $c, ApiDossier $api): ?OpcoDossier
    {
        $existing = OpcoDossier::query()->where('connector_config_id', $c->id)->where('numero_interne', $api->numeroInterne)->first();
        if ($existing?->funding_id !== null) {
            return $existing;
        }
        $fundingId = OpcoMatcher::match(OpcoCandidates::opcoValues($api), $this->candidates->unlinked($c));
        if ($fundingId === null) {
            return null;
        }
        $dossierId = FundingUpdates::of([$fundingId])[$fundingId]['dossier_id'] ?? null;

        return $dossierId === null ? null : $this->link($c, $api, $fundingId, $dossierId, 'auto');
    }

    /**
     * What the OPCO tells of the dossier, nothing written (a call of 10 s at most).
     *
     * @return array{numero_externe: string, etat_label: string, apprentice: string, employer: string, starts_on: ?string, ends_on: ?string, matches: bool}
     */
    public function previewManual(User $by, string $fundingId, string $numeroExterne, string $numeroDeca): array
    {
        [$c, $dossierId] = $this->context($by, $fundingId);
        $api = $this->fetch($c, $numeroExterne, $numeroDeca);
        $candidate = $this->candidates->of($fundingId, $dossierId);

        return [
            'numero_externe' => (string) ($api->numeroExterne ?? $numeroExterne),
            'etat_label' => OpcoDossierState::labelOf($api->etat),
            'apprentice' => trim(($api->apprentice['first_name'] ?? '').' '.($api->apprentice['last_name'] ?? '')),
            'employer' => (string) ($api->employerName ?? $api->employerSiret ?? ''),
            'starts_on' => $api->contractStartsOn,
            'ends_on' => $api->contractEndsOn,
            'matches' => $candidate !== null && OpcoMatcher::match(OpcoCandidates::opcoValues($api), [$candidate]) === $fundingId,
        ];
    }

    public function linkManual(User $by, string $fundingId, string $numeroExterne, string $numeroDeca): OpcoDossier
    {
        [$c, $dossierId] = $this->context($by, $fundingId);

        return $this->link($c, $this->fetch($c, $numeroExterne, $numeroDeca), $fundingId, $dossierId, 'manual');
    }

    public function unlink(User $by, OpcoDossier $d): void
    {
        if ($d->dossier_id === null || ! Paperwork::allows($by, OpcoRights::DOSSIERS_VIEW, $d->dossier_id)) {
            throw new NotFoundHttpException;
        }
        if (! Paperwork::allows($by, OpcoRights::DOSSIERS_UPDATE, $d->dossier_id)) {
            throw new UserFacingHttpException(403, 'Vous ne pouvez pas modifier ce dossier.');
        }
        DB::transaction(function () use ($d): void {
            $locked = OpcoDossier::query()->lockForUpdate()->findOrFail($d->id);
            if (OpcoInvoiceTransmission::query()->where('opco_dossier_id', $locked->id)->exists()) {
                throw new UserFacingHttpException(409, self::TRANSMITTED);
            }
            $locked->update(['funding_id' => null, 'dossier_id' => null, 'linked_by' => null]);
        });
    }

    private function link(ConnectorConfig $c, ApiDossier $api, string $fundingId, string $dossierId, string $by): OpcoDossier
    {
        return DB::transaction(function () use ($c, $api, $fundingId, $dossierId, $by): OpcoDossier {
            if (CommitmentInvoices::dossierBilled([$fundingId]) !== []) {
                throw ValidationException::withMessages(['numero_externe' => self::ALREADY_INVOICED]);
            }
            $other = OpcoDossier::query()->where('funding_id', $fundingId)->lockForUpdate()->first();
            if ($other !== null && ($other->connector_config_id !== $c->id || $other->numero_interne !== $api->numeroInterne)) {
                throw ValidationException::withMessages(['numero_externe' => 'Ce financement est déjà relié au dossier OPCO n° '.($other->numero_externe ?? $other->numero_interne).'.']);
            }
            $row = OpcoDossier::query()->where('connector_config_id', $c->id)->where('numero_interne', $api->numeroInterne)->lockForUpdate()->first();
            if ($row?->funding_id !== null && $row->funding_id !== $fundingId) {
                throw ValidationException::withMessages(['numero_externe' => 'Ce dossier OPCO est déjà relié à un autre financement.']);
            }
            $dossier = OpcoDossierStore::save($c, $api, ['funding_id' => $fundingId, 'dossier_id' => $dossierId, 'linked_by' => $by]);
            $changes = ['pays_directly' => true];
            if ($api->numeroExterne !== null) {
                $changes['agreement_number'] = $api->numeroExterne;
            }
            if ($api->etat === OpcoDossierState::Committed->value) {
                $changes['agreed'] = true;
                if ($api->engagementCents !== null && $api->engagementCents > 0) {
                    $changes['amount_cents'] = $api->engagementCents;
                }
            }
            FundingUpdates::apply($fundingId, $changes);

            return $dossier;
        });
    }

    /**
     * The OPCO configuration of a funding the user may change, and its dossier.
     *
     * @return array{0: ConnectorConfig, 1: string}
     */
    private function context(User $by, string $fundingId): array
    {
        $funding = FundingUpdates::of([$fundingId])[$fundingId] ?? null;
        if ($funding === null || ! Paperwork::allows($by, OpcoRights::DOSSIERS_VIEW, $funding['dossier_id'])) {
            throw new NotFoundHttpException;
        }
        if (! Paperwork::allows($by, OpcoRights::DOSSIERS_UPDATE, $funding['dossier_id'])) {
            throw new UserFacingHttpException(403, 'Vous ne pouvez pas modifier ce dossier.');
        }
        $company = Billing::dossier($funding['dossier_id'])['company_id'] ?? null;
        $c = $funding['funder_organisation_id'] === null ? null : OpcoConfigs::byFunder($funding['funder_organisation_id'], is_string($company) ? $company : null);
        if ($c === null) {
            throw ValidationException::withMessages(['numero_externe' => self::NO_CONNECTOR]);
        }

        return [$c, $funding['dossier_id']];
    }

    private function fetch(ConnectorConfig $c, string $numeroExterne, string $numeroDeca): ApiDossier
    {
        try {
            $api = $this->client->dossier($c, null, trim($numeroExterne), trim($numeroDeca), OpcoClient::PREVIEW_TIMEOUT_SECONDS);
        } catch (OpcoFailed|OpcoRetryLater $e) {
            throw new UserFacingHttpException(503, $e->getMessage());
        }

        return $api ?? throw ValidationException::withMessages(['numero_externe' => self::NOT_FOUND]);
    }
}
