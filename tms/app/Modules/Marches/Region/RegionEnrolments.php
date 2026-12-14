<?php

namespace App\Modules\Marches\Region;

use App\Modules\Marches\Commitments\CommitmentLot;
use App\Modules\Marches\Links\FundingLinks;
use App\Modules\Marches\Places\FundedEnrolments;
use App\Modules\Sessions\Public\Billing;
use App\Modules\Sessions\Public\SessionLookup;

/**
 * The enrolments the Région trainee import is about: funded by a lot of a
 * commitment with region_export, holding a place (FundedEnrolments::ENTERED:
 * waitlisted and cancelled ones are not). Bounded queries whatever the
 * number of lots.
 *
 * @phpstan-type RegionEnrolment array{enrolment_id: string, lot_id: string, commitment_id: string, dossier_id: string, session_id: string, person_id: string, status: string}
 */
final class RegionEnrolments
{
    /**
     * @param  list<string>  $lotIds
     * @return array<string, array<string, RegionEnrolment>> lot id => enrolment id => enrolment
     */
    public static function forLots(array $lotIds): array
    {
        if ($lotIds === []) {
            return [];
        }
        $lots = CommitmentLot::query()->join('public_commitments', 'public_commitments.id', '=', 'commitment_lots.commitment_id')
            ->whereIn('commitment_lots.id', $lotIds)->where('public_commitments.region_export', true)
            ->get(['commitment_lots.id', 'commitment_lots.commitment_id', 'commitment_lots.places', 'public_commitments.buyer_organisation_id']);
        if ($lots->isEmpty()) {
            return [];
        }
        $funded = FundedEnrolments::forLots($lots->pluck('id')->all(), $lots);
        $persons = SessionLookup::enrolmentPersons(array_values(array_unique(array_merge(...array_map(array_keys(...), array_values($funded))))));
        $commitments = $lots->pluck('commitment_id', 'id');

        $out = [];
        foreach ($funded as $lotId => $enrolments) {
            foreach ($enrolments as $enrolmentId => $e) {
                if (! in_array($e['status'], FundedEnrolments::ENTERED, true) || ! isset($persons[$enrolmentId])) {
                    continue;
                }
                $out[$lotId][$enrolmentId] = [
                    'enrolment_id' => (string) $enrolmentId,
                    'lot_id' => (string) $lotId,
                    'commitment_id' => (string) $commitments[$lotId],
                    'dossier_id' => $e['dossier_id'],
                    'session_id' => $e['session_id'],
                    'person_id' => $persons[$enrolmentId],
                    'status' => $e['status'],
                ];
            }
        }

        return $out;
    }

    /** @return list<RegionEnrolment> */
    public static function ofDossier(string $dossierId): array
    {
        $out = [];
        foreach (self::forLots(self::lotIdsOf($dossierId)) as $enrolments) {
            foreach ($enrolments as $id => $e) {
                if ($e['dossier_id'] === $dossierId) {
                    $out[$id] ??= $e; // an enrolment under two lots: its first
                }
            }
        }

        return array_values($out);
    }

    /** @return RegionEnrolment|null */
    public static function find(string $dossierId, string $enrolmentId): ?array
    {
        foreach (self::forLots(self::lotIdsOf($dossierId)) as $enrolments) {
            if (isset($enrolments[$enrolmentId]) && $enrolments[$enrolmentId]['dossier_id'] === $dossierId) {
                return $enrolments[$enrolmentId];
            }
        }

        return null;
    }

    /** @return list<string> */
    private static function lotIdsOf(string $dossierId): array
    {
        $fundingIds = array_column(Billing::fundingsOfDossier($dossierId), 'id');

        return array_values(array_unique(array_map(fn (CommitmentLot $l) => (string) $l->id, app(FundingLinks::class)->lotsOf($fundingIds))));
    }
}
