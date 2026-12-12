<?php

namespace App\Modules\Marches\Places;

use App\Modules\Marches\Commitments\CommitmentFundingLink;
use App\Modules\Marches\Commitments\CommitmentLot;
use App\Modules\Sessions\Public\Billing;
use Illuminate\Database\Eloquent\Collection;

/**
 * The one definition of « funded by the lot » (M1 places, M2 consumption):
 * the enrolments covered by a funding linked to the lot, not refused, whose
 * funder is still the buyer of the commitment, once per lot. Two queries
 * plus the coverage of Billing, whatever the number of lots.
 */
final class FundedEnrolments
{
    /** The states that hold a place (an abandon consumes it). */
    public const ENTERED = ['enrolled', 'confirmed', 'abandoned'];

    /**
     * @param  list<string>  $lotIds
     * @param  Collection<int, CommitmentLot>|null  $lots  the lotsWithBuyer() of $lotIds, when already read
     * @return array<string, array<string, array{status: string, session_id: string, agreed: bool, funding_id: string, dossier_id: string}>> lot id => enrolment id => state, session, whether a funding covering it is agreed (M4: only those are invoiced) and dossier (M5)
     */
    public static function forLots(array $lotIds, ?Collection $lots = null): array
    {
        if ($lotIds === []) {
            return [];
        }
        $lots = ($lots ?? self::lotsWithBuyer($lotIds))->keyBy('id');
        $links = CommitmentFundingLink::query()->whereIn('lot_id', $lots->keys()->all())->get(['lot_id', 'funding_id']);
        $coverage = Billing::fundingCoverage($links->pluck('funding_id')->all());

        $funded = [];
        foreach ($links as $link) {
            $funding = $coverage[$link->funding_id] ?? null;
            $lot = $lots->get($link->lot_id);
            if ($funding === null || $lot === null || $funding['status'] === 'refused'
                || $funding['funder_organisation_id'] !== $lot->getAttribute('buyer_organisation_id')) {
                continue;
            }
            foreach ($funding['enrolments'] as $enrolment) {
                $agreed = $funding['status'] === 'agreed' || ($funded[$link->lot_id][$enrolment['id']]['agreed'] ?? false);
                $funded[$link->lot_id][$enrolment['id']] = ['status' => $enrolment['status'], 'session_id' => $enrolment['training_session_id'], 'agreed' => $agreed, 'funding_id' => (string) $link->funding_id, 'dossier_id' => (string) $funding['dossier_id']];
            }
        }

        return $funded;
    }

    /**
     * Lots with their places and the buyer of their commitment, in one query.
     *
     * @param  list<string>  $lotIds
     * @return Collection<int, CommitmentLot>
     */
    public static function lotsWithBuyer(array $lotIds): Collection
    {
        return CommitmentLot::query()->join('public_commitments', 'public_commitments.id', '=', 'commitment_lots.commitment_id')
            ->whereIn('commitment_lots.id', $lotIds)
            ->get(['commitment_lots.id', 'commitment_lots.places', 'public_commitments.buyer_organisation_id']);
    }
}
