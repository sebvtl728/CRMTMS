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

    /**
     * « 3 sessions réalisées sur 11 commandées · 1 annulée facturée · 49 600,00 € ».
     *
     * @param  array{ordered: ?int, linked: int, due: int, cancelled_billed: int, amount_cents: ?int}  $s
     */
    public static function sessions(array $s): string
    {
        $parts = [$s['due'].' session'.($s['due'] > 1 ? 's' : '').' réalisée'.($s['due'] > 1 ? 's' : '')
            .($s['ordered'] === null ? '' : ' sur '.$s['ordered'].' commandée'.($s['ordered'] > 1 ? 's' : ''))];
        if ($s['cancelled_billed'] > 0) {
            $parts[] = $s['cancelled_billed'].' annulée'.($s['cancelled_billed'] > 1 ? 's' : '').' facturée'.($s['cancelled_billed'] > 1 ? 's' : '');
        }
        if ($s['amount_cents'] !== null) {
            $parts[] = Money::display($s['amount_cents']);
        }

        return implode(' · ', $parts);
    }
}
