<?php

namespace App\Modules\Marches\Consumption;

use App\Modules\Marches\Alerts\CommitmentAlerts;
use App\Modules\Marches\Money;

/** French labels of a quantity (places, hours, amount) for the screens; null where nothing applies. */
final class Labels
{
    /**
     * @param  array{places: ?int, minutes: ?int, amount_cents: ?int}  $q
     * @return array{places: ?string, hours: ?string, amount: ?string}
     */
    public static function of(array $q): array
    {
        return [
            'places' => $q['places'] === null ? null : (string) $q['places'],
            'hours' => $q['minutes'] === null ? null : CommitmentAlerts::hours($q['minutes']),
            'amount' => $q['amount_cents'] === null ? null : Money::display($q['amount_cents']),
        ];
    }
}
