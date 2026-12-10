<?php

namespace App\Modules\Marches\Blocks;

use App\Modules\Core\Users\User;
use App\Modules\Marches\Commitments\PublicCommitment;
use App\Modules\Marches\Links\FundingLinks;
use App\Modules\Marches\Links\LotProposal;
use App\Modules\Marches\Money;
use App\Modules\Marches\Permissions;
use App\Modules\Sessions\Public\Billing;

/**
 * « Marché / lot » in the Informations card of a dossier (placement
 * « info »): the fundings of the dossier by a buyer of a commitment, the
 * lot they are linked to, the lot proposed and the lots to choose from.
 * Choosing a lot links them all (FundingLinks::setDossierLot).
 */
final class DossierCommitmentBlock
{
    /** @return array{title: string, empty: string, rows: list<array<string, mixed>>, component: string, props: array<string, mixed>, placement: string}|null */
    public static function for(string $dossierId, User $viewer): ?array
    {
        if (! $viewer->can(Permissions::VIEW)) {
            return null;
        }
        $fundings = array_values(array_filter(Billing::fundingsOfDossier($dossierId), fn (array $f) => $f['funder_organisation_id'] !== null));
        $buyers = PublicCommitment::query()->whereIn('buyer_organisation_id', array_column($fundings, 'funder_organisation_id'))
            ->distinct()->pluck('buyer_organisation_id')->all();
        $fundings = array_values(array_filter($fundings, fn (array $f) => in_array($f['funder_organisation_id'], $buyers, true)));
        if ($fundings === []) {
            return null;
        }
        $lots = app(FundingLinks::class)->lotsOf(array_column($fundings, 'id'));
        $counted = array_values(array_filter($fundings, fn (array $f) => $f['status'] !== 'refused'));
        $linkedLots = array_unique(array_map(fn (array $f) => isset($lots[$f['id']]) ? $lots[$f['id']]->id : '', $counted));
        $current = count($linkedLots) === 1 && reset($linkedLots) !== '' ? reset($linkedLots) : null;
        $unlinked = array_values(array_filter($counted, fn (array $f) => ! isset($lots[$f['id']])));
        $proposed = $current === null && $unlinked !== [] ? LotProposal::for($unlinked[0]['id'])?->id : null;

        return [
            'title' => 'Marché / lot',
            'empty' => '',
            'rows' => [],
            'component' => 'marches.dossier',
            'placement' => 'info',
            'props' => [
                'dossier_id' => $dossierId,
                'fundings' => array_map(fn (array $f) => [
                    'id' => $f['id'],
                    'label' => $f['type_label'].' · '.Money::display($f['amount_cents']).($f['status'] === 'refused' ? ' (refusé)' : ''),
                    'lot' => isset($lots[$f['id']]) && $lots[$f['id']]->commitment !== null
                        ? ['id' => $lots[$f['id']]->id, 'commitment_id' => $lots[$f['id']]->commitment_id,
                            'label' => LotChoices::label($lots[$f['id']]->commitment->title, $lots[$f['id']]->commitment->reference, $lots[$f['id']])]
                        : null,
                ], $fundings),
                'current_lot_id' => $current,
                'proposed_lot_id' => $proposed,
                'choices' => LotChoices::for($viewer, $buyers),
                'can_manage' => $viewer->can(Permissions::MANAGE),
            ],
        ];
    }
}
