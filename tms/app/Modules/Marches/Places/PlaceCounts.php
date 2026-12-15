<?php

namespace App\Modules\Marches\Places;

use App\Modules\Marches\Commitments\CommitmentLot;
use App\Modules\Marches\Commitments\CommitmentSessionLink;
use App\Modules\Marches\SessionLots\SessionDues;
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
    /**
     * @param  list<string>  $lotIds
     * @return array<string, Counts>
     */
    public static function forLots(array $lotIds): array
    {
        if ($lotIds === []) {
            return [];
        }
        $lots = FundedEnrolments::lotsWithBuyer($lotIds);
        $funded = FundedEnrolments::forLots($lotIds, $lots);
        $states = array_map(fn (array $enrolments) => array_column($enrolments, 'status'), $funded);
        // A « session » lot: its places are the trainees of its sessions, funded or not (spec 2026-12-15 § 4.1).
        $dues = SessionDues::forLots(SessionDues::sessionLotIds($lotIds));

        return $lots->mapWithKeys(function (CommitmentLot $lot) use ($states, $dues) {
            $byState = array_count_values($states[$lot->id] ?? []);
            $entered = isset($dues[$lot->id])
                ? array_sum(array_column($dues[$lot->id], 'held'))
                : array_sum(array_map(fn (string $s) => $byState[$s] ?? 0, FundedEnrolments::ENTERED));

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
        $result = [];
        foreach (self::inSessions($lotIds) as $lotId => $sessions) {
            foreach ($sessions as $sessionId => $state) {
                if ($state['held'] > $state['funded']) {
                    $result[$lotId][$sessionId] = $state['held'] - $state['funded'];
                }
            }
        }

        return $result;
    }

    /**
     * Per lot, each session filed under it: its trainees holding a place
     * (held) and those of them a funding linked to the lot covers (funded).
     *
     * @param  list<string>  $lotIds
     * @return array<string, array<string, array{held: int, funded: int}>>
     */
    public static function inSessions(array $lotIds): array
    {
        if ($lotIds === []) {
            return [];
        }
        // A « session » lot funds no trainee: no « without funding » state.
        $lotIds = array_values(array_diff($lotIds, SessionDues::sessionLotIds($lotIds)));
        if ($lotIds === []) {
            return [];
        }
        $sessionLinks = CommitmentSessionLink::query()->whereIn('lot_id', $lotIds)->get(['lot_id', 'training_session_id']);
        if ($sessionLinks->isEmpty()) {
            return [];
        }
        $held = SessionLookup::heldEnrolments($sessionLinks->pluck('training_session_id')->all());
        $funded = FundedEnrolments::forLots($lotIds);

        $result = [];
        foreach ($sessionLinks as $link) {
            $mine = $held[$link->training_session_id] ?? [];
            $result[$link->lot_id][$link->training_session_id] = [
                'held' => count($mine),
                'funded' => count(array_filter($mine, fn (string $id) => isset($funded[$link->lot_id][$id]))),
            ];
        }

        return $result;
    }
}
