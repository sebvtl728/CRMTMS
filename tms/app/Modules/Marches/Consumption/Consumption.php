<?php

namespace App\Modules\Marches\Consumption;

use App\Modules\Core\References\ReferenceItem;
use App\Modules\Marches\Commitments\CommitmentLot;
use App\Modules\Marches\Money;
use App\Modules\Marches\Orders\CommitmentOrder;
use App\Modules\Marches\Places\FundedEnrolments;
use App\Modules\Sessions\Public\RealisedHours;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * What a commitment consumes (spec M2 § 5), read on demand: the places and
 * realised minutes of the trainees funded by each lot (FundedEnrolments,
 * only the states that hold a place), priced by the unit of the lot
 * (meta.unit: hour → minutes × price / 60, place → places × price, else no
 * amount). Per order (its session), per lot (whole lot, planned: the same
 * trainees on their planned minutes, under orders,
 * ordered, sessions with funded trainees but no order) and per
 * commitment. A fixed number of queries whatever the number of lots,
 * orders or trainees.
 *
 * @phpstan-type Quantity array{places: int, minutes: int, amount_cents: ?int}
 * @phpstan-type Ordered array{places: ?int, minutes: ?int, amount_cents: ?int}
 * @phpstan-type LotConsumption array{total: Quantity, planned: Quantity, under_orders: Quantity, ordered: Ordered, without_order: array<string, int>}
 * @phpstan-type CommitmentConsumption array{orders: array<string, Quantity>, lots: array<string, LotConsumption>, commitment: Quantity}
 */
final class Consumption
{
    /**
     * @param  list<string>  $commitmentIds
     * @return array<string, CommitmentConsumption>
     */
    public static function forCommitments(array $commitmentIds): array
    {
        if ($commitmentIds === []) {
            return [];
        }
        $lots = CommitmentLot::query()->whereIn('commitment_id', $commitmentIds)->get(['id', 'commitment_id', 'unit_price', 'pricing_unit_id']);
        $orders = CommitmentOrder::query()->whereIn('commitment_id', $commitmentIds)->get(['id', 'commitment_id', 'lot_id', 'training_session_id', 'places', 'hours', 'amount']);
        $units = ReferenceItem::query()->whereKey($lots->pluck('pricing_unit_id')->filter()->unique()->values()->all())->get(['id', 'meta'])
            ->mapWithKeys(fn (ReferenceItem $i) => [$i->id => data_get($i->meta, 'unit')])->all();

        $funded = FundedEnrolments::forLots($lots->pluck('id')->all());
        $entered = [];
        foreach ($funded as $lotId => $enrolments) {
            $entered[$lotId] = array_filter($enrolments, fn (array $e) => in_array($e['status'], FundedEnrolments::ENTERED, true));
        }
        $ids = array_values(array_unique(array_merge([], ...array_map('array_keys', array_values($entered)))));
        $hours = RealisedHours::forEnrolments($ids);
        $minutes = array_map(fn (array $h) => $h['realised_minutes'], $hours);
        // What the trainees are due (their planned hours, else the session's): shown beside the realised ones.
        $plannedMinutes = array_map(fn (array $h) => $h['enrolment_planned_minutes'], $hours);

        /** @var array<string, CommitmentConsumption> $result */
        $result = [];
        foreach ($commitmentIds as $commitmentId) {
            $result[$commitmentId] = ['orders' => [], 'lots' => [], 'commitment' => ['places' => 0, 'minutes' => 0, 'amount_cents' => null]];
        }

        foreach ($lots as $lot) {
            $unit = $lot->pricing_unit_id === null ? null : ($units[$lot->pricing_unit_id] ?? null);
            $price = $lot->unitPriceCents();
            $mine = $entered[$lot->id] ?? [];
            $lotOrders = $orders->where('lot_id', $lot->id);
            $orderedSessions = $lotOrders->pluck('training_session_id')->filter()->all();

            $total = self::quantity($mine, $minutes, $unit, $price);
            // Each ordered quantity is compared with the trainees of the orders that give it, never of an order leaving it empty.
            $under = [];
            foreach (['places' => fn (CommitmentOrder $o) => $o->places, 'minutes' => fn (CommitmentOrder $o) => $o->hours, 'amount_cents' => fn (CommitmentOrder $o) => $o->amount] as $key => $given) {
                $sessions = $lotOrders->filter(fn (CommitmentOrder $o) => $given($o) !== null)->pluck('training_session_id')->filter()->all();
                $under[$key] = self::quantity(array_filter($mine, fn (array $e) => in_array($e['session_id'], $sessions, true)), $minutes, $unit, $price)[$key];
            }
            $without = [];
            foreach ($mine as $enrolment) {
                if (! in_array($enrolment['session_id'], $orderedSessions, true)) {
                    $without[$enrolment['session_id']] = ($without[$enrolment['session_id']] ?? 0) + 1;
                }
            }

            foreach ($lotOrders as $order) {
                $result[$lot->commitment_id]['orders'][$order->id] = self::quantity(
                    $order->training_session_id === null ? [] : array_filter($mine, fn (array $e) => $e['session_id'] === $order->training_session_id),
                    $minutes, $unit, $price);
            }

            $result[$lot->commitment_id]['lots'][$lot->id] = [
                'total' => $total,
                'planned' => self::quantity($mine, $plannedMinutes, $unit, $price),
                'under_orders' => $under,
                'ordered' => self::ordered($lotOrders->all()),
                'without_order' => $without,
            ];
            $sum = $result[$lot->commitment_id]['commitment'];
            $result[$lot->commitment_id]['commitment'] = [
                'places' => $sum['places'] + $total['places'],
                'minutes' => $sum['minutes'] + $total['minutes'],
                'amount_cents' => $total['amount_cents'] === null ? $sum['amount_cents'] : ($sum['amount_cents'] ?? 0) + $total['amount_cents'],
            ];
        }

        return $result;
    }

    /**
     * @param  array<string, array{status: string, session_id: string}>  $enrolments
     * @param  array<string, int>  $minutes
     * @return array{places: int, minutes: int, amount_cents: ?int}
     */
    private static function quantity(array $enrolments, array $minutes, ?string $unit, ?int $price): array
    {
        $places = count($enrolments);
        $total = array_sum(array_map(fn (string $id) => $minutes[$id] ?? 0, array_keys($enrolments)));

        return ['places' => $places, 'minutes' => $total, 'amount_cents' => self::amount($unit, $price, $places, $total)];
    }

    private static function amount(?string $unit, ?int $price, int $places, int $minutes): ?int
    {
        if ($price === null) {
            return null;
        }

        return match ($unit) {
            'hour' => BigDecimal::of($price)->multipliedBy($minutes)->dividedBy(60, 0, RoundingMode::HALF_UP)->toInt(),
            'place' => $price * $places,
            default => null,
        };
    }

    /**
     * Σ of the orders; null for a quantity none of them gives.
     *
     * @param  list<CommitmentOrder>  $orders
     * @return array{places: ?int, minutes: ?int, amount_cents: ?int}
     */
    private static function ordered(array $orders): array
    {
        $sum = fn (callable $value) => array_reduce($orders, function (?int $carry, CommitmentOrder $o) use ($value) {
            $v = $value($o);

            return $v === null ? $carry : ($carry ?? 0) + $v;
        }, null);

        return [
            'places' => $sum(fn (CommitmentOrder $o) => $o->places),
            'minutes' => $sum(fn (CommitmentOrder $o) => $o->orderedMinutes()),
            'amount_cents' => $sum(fn (CommitmentOrder $o) => $o->amount === null ? null : Money::cents($o->amount)),
        ];
    }
}
