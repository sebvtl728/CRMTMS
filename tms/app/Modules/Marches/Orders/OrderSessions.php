<?php

namespace App\Modules\Marches\Orders;

use Illuminate\Support\Collection;

/**
 * The sessions an order targets: those of a multi-session order
 * (commitment_order_sessions) and the one session of an order (M2,
 * training_session_id). Every reading of « the sessions of an order » or
 * « the order of a session » goes through here.
 */
final class OrderSessions
{
    /**
     * @param  Collection<int, CommitmentOrder>  $orders
     * @return array<string, list<string>> order id => session ids
     */
    public static function forOrders(Collection $orders): array
    {
        $out = [];
        foreach ($orders as $order) {
            $out[$order->id] = $order->training_session_id === null ? [] : [(string) $order->training_session_id];
        }
        if ($out === []) {
            return [];
        }
        $rows = CommitmentOrderSession::query()->whereIn('order_id', array_keys($out))->orderBy('created_at')->orderBy('id')
            ->get(['order_id', 'training_session_id']);
        foreach ($rows as $row) {
            $out[$row->order_id][] = (string) $row->training_session_id;
        }

        return $out;
    }

    /**
     * @param  list<string>  $sessionIds
     * @return array<string, CommitmentOrder> session id => its order (not deleted)
     */
    public static function orderOfSessions(array $sessionIds): array
    {
        if ($sessionIds === []) {
            return [];
        }
        $out = [];
        foreach (CommitmentOrder::query()->whereIn('training_session_id', $sessionIds)->get() as $order) {
            $out[(string) $order->training_session_id] = $order;
        }
        $rows = CommitmentOrderSession::query()->whereIn('training_session_id', $sessionIds)->get(['order_id', 'training_session_id']);
        $orders = CommitmentOrder::query()->whereKey($rows->pluck('order_id')->unique()->values()->all())->get()->keyBy('id');
        foreach ($rows as $row) {
            if (isset($orders[$row->order_id])) {
                $out[(string) $row->training_session_id] = $orders[$row->order_id];
            }
        }

        return $out;
    }

    /** Whether a live order targets $sessionId (either way). */
    public static function targeted(string $sessionId, ?string $exceptOrderId = null): bool
    {
        $orders = array_filter(self::orderOfSessions([$sessionId]), fn (CommitmentOrder $o) => $o->id !== $exceptOrderId);

        return $orders !== [];
    }
}
