<?php

namespace App\Modules\Marches\Links;

use App\Modules\Marches\Commitments\CommitmentLot;
use App\Modules\Sessions\Public\Billing;

/**
 * The lot to propose to a funding (spec M1 § 7): every session of the
 * enrolments it covers is filed under one same lot, whose commitment has
 * the funder for buyer; otherwise none. Proposes only: never writes.
 */
final class LotProposal
{
    public static function for(string $fundingId): ?CommitmentLot
    {
        $funding = Billing::fundingCoverage([$fundingId])[$fundingId] ?? null;
        if ($funding === null || $funding['funder_organisation_id'] === null || $funding['enrolments'] === []) {
            return null;
        }
        $sessionIds = array_values(array_unique(array_column($funding['enrolments'], 'training_session_id')));
        $lots = app(SessionLinks::class)->lotsOf($sessionIds);
        $lotIds = array_unique(array_map(fn (CommitmentLot $l) => $l->id, $lots));
        if (count($lots) !== count($sessionIds) || count($lotIds) !== 1) {
            return null;
        }
        $lot = reset($lots);

        return $lot->commitment?->buyer_organisation_id === $funding['funder_organisation_id'] ? $lot : null;
    }
}
