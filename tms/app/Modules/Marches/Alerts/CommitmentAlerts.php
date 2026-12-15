<?php

namespace App\Modules\Marches\Alerts;

use App\Modules\Marches\Commitments\CommitmentLot;
use App\Modules\Marches\Commitments\PublicCommitment;
use App\Modules\Marches\Consumption\Consumption;
use App\Modules\Marches\MarchesSettings;
use App\Modules\Marches\Money;
use App\Modules\Marches\Orders\CommitmentOrder;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;

/**
 * The alerts of commitments (spec M2 § 6), in Paris days:
 *  - overrun (until OVERRUN_GRACE_DAYS after the end of the commitment):
 *    places and hours of a lot over its places and hours, of an order over
 *    what it orders, of the orders of a lot over their sum (only with two
 *    orders or more: with one, the order says it); amount of an order over
 *    its amount, of the commitment over its maximum;
 *  - end near: the end of the commitment or of an order within the notice
 *    of MarchesSettings (not passed).
 * Commitment first, then each lot and its orders.
 *
 * @phpstan-type Alert array{kind: 'overrun'|'ending', label: string}
 */
final class CommitmentAlerts
{
    public const OVERRUN_GRACE_DAYS = 90;

    /**
     * @param  Collection<int, PublicCommitment>  $commitments
     * @return array<string, list<Alert>>
     */
    public static function for(Collection $commitments, ?CarbonImmutable $today = null): array
    {
        $today ??= CarbonImmutable::now('Europe/Paris')->startOfDay();
        $ids = $commitments->pluck('id')->all();
        if ($ids === []) {
            return [];
        }
        $notice = MarchesSettings::endingNoticeDays();
        $consumption = Consumption::forCommitments($ids);
        $lots = CommitmentLot::query()->whereIn('commitment_id', $ids)->orderBy('position')->orderBy('number')->get(['id', 'commitment_id', 'number', 'places', 'hours', 'sessions']);
        $orders = CommitmentOrder::query()->whereIn('commitment_id', $ids)->orderBy('ordered_on')->orderBy('number')->get(['id', 'lot_id', 'number', 'places', 'hours', 'amount', 'ends_on', 'sessions']);

        $alerts = [];
        foreach ($commitments as $commitment) {
            $mine = [];
            $ends = CarbonImmutable::parse($commitment->ends_on->toDateString(), 'Europe/Paris');
            $c = $consumption[$commitment->id];
            $overrun = $today->lte($ends->addDays(self::OVERRUN_GRACE_DAYS));

            if ($overrun && $commitment->max_amount !== null && $c['commitment']['amount_cents'] !== null) {
                self::over($mine, 'Marché', $c['commitment']['amount_cents'], Money::cents((string) $commitment->max_amount), 'amount', 'le montant maximum');
            }
            self::ending($mine, 'Fin du marché', $ends, $today, $notice);

            foreach ($lots->where('commitment_id', $commitment->id) as $lot) {
                $label = 'Lot '.$lot->number;
                $lc = $c['lots'][$lot->id];
                $lotOrders = $orders->where('lot_id', $lot->id);
                if ($overrun && isset($lc['sessions'])) {
                    self::over($mine, $label, $lc['sessions']['linked'], $lot->sessions, 'sessions', 'le lot');
                }
                if ($overrun) {
                    self::over($mine, $label, $lc['total']['places'], $lot->places, 'places', 'le lot');
                    self::over($mine, $label, $lc['total']['minutes'], $lot->hours === null ? null : intdiv(Money::cents((string) $lot->hours) * 60, 100), 'minutes', 'le lot');
                    if ($lotOrders->count() > 1) {
                        foreach (['places', 'minutes', 'amount_cents'] as $key) {
                            self::over($mine, $label, $lc['under_orders'][$key], $lc['ordered'][$key], $key, 'les bons de commande');
                        }
                    }
                }
                foreach ($lotOrders as $order) {
                    $oc = $c['orders'][$order->id];
                    if ($overrun && isset($oc['sessions'])) {
                        self::over($mine, $order->number, $oc['sessions']['linked'], $order->sessions, 'sessions', 'commandé');
                    }
                    if ($overrun) {
                        self::over($mine, $order->number, $oc['places'], $order->places, 'places', 'commandé');
                        self::over($mine, $order->number, $oc['minutes'], $order->orderedMinutes(), 'minutes', 'commandé');
                        self::over($mine, $order->number, $oc['amount_cents'], $order->amount === null ? null : Money::cents($order->amount), 'amount', 'commandé');
                    }
                    if ($order->ends_on !== null) {
                        self::ending($mine, 'Fin de '.$order->number, CarbonImmutable::parse($order->ends_on->toDateString(), 'Europe/Paris'), $today, $notice);
                    }
                }
            }
            $alerts[$commitment->id] = $mine;
        }

        return $alerts;
    }

    /** @param list<Alert> $alerts */
    private static function over(array &$alerts, string $who, ?int $value, ?int $limit, string $kind, string $than): void
    {
        if ($value === null || $limit === null || $value <= $limit) {
            return;
        }
        $diff = $value - $limit;
        $text = match ($kind) {
            'places' => $diff.' '.($diff > 1 ? 'places' : 'place'),
            'sessions' => $diff.' '.($diff > 1 ? 'sessions' : 'session'),
            'minutes' => self::hours($diff),
            default => Money::display($diff),
        };
        $alerts[] = ['kind' => 'overrun', 'label' => "{$who} : {$text} de plus que {$than}"];
    }

    /** @param list<Alert> $alerts */
    private static function ending(array &$alerts, string $what, CarbonImmutable $ends, CarbonImmutable $today, int $notice): void
    {
        $days = (int) $today->diffInDays($ends, false);
        if ($days < 0 || $days > $notice) {
            return;
        }
        $alerts[] = ['kind' => 'ending', 'label' => $what.($days === 0 ? ' aujourd\'hui' : ' dans '.$days.' '.($days > 1 ? 'jours' : 'jour'))];
    }

    /** 150 → « 2 h 30 », 120 → « 2 h ». */
    public static function hours(int $minutes): string
    {
        $h = number_format(intdiv($minutes, 60), 0, ',', ' ');
        $m = $minutes % 60;

        return $m === 0 ? "{$h} h" : sprintf('%s h %02d', $h, $m);
    }
}
