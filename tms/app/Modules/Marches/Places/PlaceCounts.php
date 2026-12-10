<?php

namespace App\Modules\Marches\Places;

use App\Modules\Marches\Commitments\CommitmentFundingLink;
use App\Modules\Marches\Commitments\CommitmentLot;
use App\Modules\Marches\Commitments\CommitmentSessionLink;
use App\Modules\Sessions\Public\Billing;
use App\Modules\Sessions\Public\SessionLookup;

/**
 * The places of lots (decision of 2026-12-10: the trainees the market
 * funds). A place = an enrolment covered by a funding linked to the lot,
 * once per lot: entered when enrolled, confirmed or abandoned (an abandon
 * consumes the place), waitlisted apart; refused fundings and cancelled
 * enrolments never count. remaining = bought − entered (negative on an
 * overrun), null without bought places.
 *
 * @phpstan-type Counts array{bought: ?int, entered: int, abandoned: int, waitlisted: int, remaining: ?int}
 */
final class PlaceCounts
{
    private const ENTERED = ['enrolled', 'confirmed', 'abandoned'];

    /**
     * @param  list<string>  $lotIds
     * @return array<string, Counts>
     */
    public static function forLots(array $lotIds): array
    {
        if ($lotIds === []) {
            return [];
        }
        $lots = CommitmentLot::query()->whereKey($lotIds)->get(['id', 'places']);
        $links = CommitmentFundingLink::query()->whereIn('lot_id', $lots->pluck('id')->all())->get(['lot_id', 'funding_id']);
        $coverage = Billing::fundingCoverage($links->pluck('funding_id')->all());

        $states = [];
        foreach ($links as $link) {
            $funding = $coverage[$link->funding_id] ?? null;
            if ($funding === null || $funding['status'] === 'refused') {
                continue;
            }
            foreach ($funding['enrolments'] as $enrolment) {
                $states[$link->lot_id][$enrolment['id']] = $enrolment['status'];
            }
        }

        return $lots->mapWithKeys(function (CommitmentLot $lot) use ($states) {
            $byState = array_count_values($states[$lot->id] ?? []);
            $entered = array_sum(array_map(fn (string $s) => $byState[$s] ?? 0, self::ENTERED));

            return [$lot->id => [
                'bought' => $lot->places,
                'entered' => $entered,
                'abandoned' => $byState['abandoned'] ?? 0,
                'waitlisted' => $byState['waitlisted'] ?? 0,
                'remaining' => $lot->places === null ? null : $lot->places - $entered,
            ]];
        })->all();
    }

    /**
     * The sum of the lots of each commitment; remaining null when one of its
     * lots has no bought places.
     *
     * @param  list<string>  $commitmentIds
     * @return array<string, Counts>
     */
    public static function forCommitments(array $commitmentIds): array
    {
        if ($commitmentIds === []) {
            return [];
        }
        $lots = CommitmentLot::query()->whereIn('commitment_id', $commitmentIds)->get(['id', 'commitment_id']);
        $counts = self::forLots($lots->pluck('id')->all());

        $sums = [];
        foreach ($commitmentIds as $id) {
            $mine = $lots->where('commitment_id', $id)->map(fn (CommitmentLot $l) => $counts[$l->id])->values();
            $capped = $mine->every(fn (array $c) => $c['bought'] !== null);
            $bought = $mine->sum(fn (array $c) => $c['bought'] ?? 0);
            $entered = $mine->sum('entered');
            $sums[$id] = [
                'bought' => $mine->isEmpty() ? null : $bought,
                'entered' => $entered,
                'abandoned' => $mine->sum('abandoned'),
                'waitlisted' => $mine->sum('waitlisted'),
                'remaining' => $capped && $mine->isNotEmpty() ? $bought - $entered : null,
            ];
        }

        return $sums;
    }

    /**
     * Per lot, the sessions filed under it whose trainees holding a place
     * are not funded by the lot, with their number (none: left out).
     *
     * @param  list<string>  $lotIds
     * @return array<string, array<string, int>>
     */
    public static function unfundedInSessions(array $lotIds): array
    {
        if ($lotIds === []) {
            return [];
        }
        $sessionLinks = CommitmentSessionLink::query()->whereIn('lot_id', $lotIds)->get(['lot_id', 'training_session_id']);
        if ($sessionLinks->isEmpty()) {
            return [];
        }
        $held = SessionLookup::heldEnrolments($sessionLinks->pluck('training_session_id')->all());
        $fundingLinks = CommitmentFundingLink::query()->whereIn('lot_id', $lotIds)->get(['lot_id', 'funding_id']);
        $coverage = Billing::fundingCoverage($fundingLinks->pluck('funding_id')->all());
        $funded = [];
        foreach ($fundingLinks as $link) {
            if (($coverage[$link->funding_id]['status'] ?? 'refused') === 'refused') {
                continue;
            }
            foreach ($coverage[$link->funding_id]['enrolments'] as $enrolment) {
                $funded[$link->lot_id][$enrolment['id']] = true;
            }
        }

        $result = [];
        foreach ($sessionLinks as $link) {
            $missing = count(array_filter($held[$link->training_session_id] ?? [], fn (string $id) => ! isset($funded[$link->lot_id][$id])));
            if ($missing > 0) {
                $result[$link->lot_id][$link->training_session_id] = $missing;
            }
        }

        return $result;
    }
}
