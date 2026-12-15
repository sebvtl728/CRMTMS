<?php

namespace App\Modules\Marches\SessionLots;

use App\Modules\Core\References\ReferenceItem;
use App\Modules\Marches\Commitments\CommitmentLot;
use App\Modules\Marches\Commitments\CommitmentSessionLink;
use App\Modules\Marches\Places\FundedEnrolments;
use App\Modules\Sessions\Public\RealisedHours;
use App\Modules\Sessions\Public\SessionLookup;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;

/**
 * The state of each session of the « session » lots (pricing unit
 * meta.unit = session, spec 2026-12-15 § 4.1, § 4.4, § 5 bis 6), read once
 * for billing, consumption, places, alerts, reports and the session block:
 *
 *  - due: a realised minute up to the month (enrolments that hold a place;
 *    every enrolment once the session is cancelled: a started session
 *    stays billed);
 *  - cancellation: cancelled with no minute, for a reason ticked
 *    meta.billable_cancellation, the lot having a price and a rate;
 *  - cancelled: cancelled otherwise;
 *  - planned: not started yet.
 *
 * A trainee's funding linked to such a lot plays no part. A fixed number
 * of queries whatever the number of lots, sessions and trainees.
 *
 * @phpstan-type SessionDue array{session_id: string, label: string, state: 'due'|'cancellation'|'planned'|'cancelled', held: int, minutes: int, cancelled_on: ?string, enrolment_minutes: array<string, int>}
 */
final class SessionDues
{
    /**
     * @param  list<string>  $lotIds
     * @param  ?string  $untilMonth  « 2027-02 »; null: the current Paris month
     * @return array<string, array<string, SessionDue>> lot id => session id => due, only the « session » lots
     */
    public static function forLots(array $lotIds, ?string $untilMonth = null): array
    {
        if ($lotIds === []) {
            return [];
        }
        $month = $untilMonth ?? CarbonImmutable::now('Europe/Paris')->format('Y-m');
        $lots = CommitmentLot::query()->whereKey($lotIds)->get(['id', 'unit_price', 'pricing_unit_id', 'cancellation_rate']);
        $units = self::units($lots->pluck('pricing_unit_id')->filter()->unique()->values()->all());
        $lots = $lots->filter(fn (CommitmentLot $l) => $l->pricing_unit_id !== null && ($units[$l->pricing_unit_id] ?? null) === 'session')->keyBy('id');
        if ($lots->isEmpty()) {
            return [];
        }

        $links = CommitmentSessionLink::query()->whereIn('lot_id', $lots->keys()->all())->orderBy('created_at')->orderBy('id')
            ->get(['lot_id', 'training_session_id']);
        $sessions = SessionLookup::many($links->pluck('training_session_id')->map(fn ($id) => (string) $id)->unique()->values()->all());
        $enrolments = SessionLookup::enrolmentsOfSessions(array_keys($sessions));
        $minutes = RealisedHours::cumulativeUntil(array_merge([], ...array_map(fn (array $rows) => array_column($rows, 'id'), array_values($enrolments))), $month, false);
        $reasons = ReferenceItem::withTrashed()->whereKey(array_values(array_unique(array_filter(array_column($sessions, 'cancel_reason_id')))))
            ->get(['id', 'meta'])->filter(fn (ReferenceItem $i) => ($i->meta['billable_cancellation'] ?? false) === true)->pluck('id')->flip()->all();

        $out = [];
        foreach ($lots as $lot) {
            $out[$lot->id] = [];
        }
        foreach ($links as $link) {
            $session = $sessions[(string) $link->training_session_id] ?? null;
            if ($session === null) {
                continue;
            }
            $lot = $lots[$link->lot_id];
            $cancelled = $session['status'] === 'cancelled';
            $held = 0;
            $byEnrolment = [];
            foreach ($enrolments[$session['id']] ?? [] as $e) {
                $holds = in_array($e['status'], FundedEnrolments::ENTERED, true);
                $held += $holds ? 1 : 0;
                if (($holds || $cancelled) && ($minutes[$e['id']] ?? 0) > 0) {
                    $byEnrolment[$e['id']] = $minutes[$e['id']];
                }
            }
            $total = array_sum($byEnrolment);
            $indemnity = self::indemnityCents($lot);
            $state = match (true) {
                $total > 0 => 'due',
                $cancelled && isset($reasons[$session['cancel_reason_id']]) && $indemnity !== null && $indemnity > 0 => 'cancellation',
                $cancelled => 'cancelled',
                default => 'planned',
            };
            $out[$lot->id][$session['id']] = [
                'session_id' => $session['id'], 'label' => $session['label'], 'state' => $state, 'held' => $cancelled ? 0 : $held,
                'minutes' => $total, 'cancelled_on' => $session['cancelled_on'], 'enrolment_minutes' => $byEnrolment,
            ];
        }

        return $out;
    }

    /**
     * The « session » lots among $lotIds (one query).
     *
     * @param  list<string>  $lotIds
     * @return list<string>
     */
    public static function sessionLotIds(array $lotIds): array
    {
        if ($lotIds === []) {
            return [];
        }

        return CommitmentLot::query()->whereKey($lotIds)
            ->whereIn('pricing_unit_id', ReferenceItem::withTrashed()->where('list', 'pricing_unit')->whereRaw("meta->>'unit' = 'session'")->select('id'))
            ->pluck('id')->map(fn ($id) => (string) $id)->all();
    }

    /** The cancellation fee of a session of $lot in cents (price × rate, to the nearest cent), null without price or rate. */
    public static function indemnityCents(CommitmentLot $lot): ?int
    {
        $price = $lot->unitPriceCents();
        $rate = $lot->cancellationRate();
        if ($price === null || $rate === null || $rate->isZero()) {
            return null;
        }

        return BigDecimal::of($price)->multipliedBy($rate)->dividedBy(100, 0, RoundingMode::HalfUp)->toInt();
    }

    /** « 10 % », « 12,5 % » from a stored rate (« 12.50 »). */
    public static function rateLabel(string $rate): string
    {
        $text = rtrim(rtrim(BigDecimal::of($rate)->toScale(2)->__toString(), '0'), '.');

        return str_replace('.', ',', $text).' %';
    }

    /**
     * @param  list<string>  $ids
     * @return array<string, mixed> pricing unit id => meta.unit
     */
    private static function units(array $ids): array
    {
        return $ids === [] ? [] : ReferenceItem::withTrashed()->whereKey($ids)->get(['id', 'meta'])
            ->mapWithKeys(fn (ReferenceItem $i) => [$i->id => $i->meta['unit'] ?? null])->all();
    }
}
