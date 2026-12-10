<?php

namespace App\Modules\Marches;

use Brick\Math\BigDecimal;

/**
 * Amounts of the module in integer cents (brick/math, never a float):
 * stored numeric(12,2), typed in French (« 12 500,50 »).
 */
final class Money
{
    /** A decimal typed in French or not as « 12500.5 »; null when it is not a positive number with two decimals at most. */
    public static function normalise(mixed $value): ?string
    {
        if (is_int($value)) {
            $value = (string) $value;
        }
        if (! is_string($value)) {
            return null;
        }
        $value = str_replace([' ', "\u{00A0}", "\u{202F}", ','], ['', '', '', '.'], trim($value));

        return preg_match('/^\d{1,10}(\.\d{1,2})?$/', $value) === 1 ? $value : null;
    }

    /** « 12.5 » → 1250. */
    public static function cents(string $decimal): int
    {
        return BigDecimal::of($decimal)->toScale(2)->getUnscaledValue()->toInt();
    }

    /** 1250050 → « 12 500,50 € ». */
    public static function display(int $cents): string
    {
        $sign = $cents < 0 ? '-' : '';
        $cents = abs($cents);

        return $sign.number_format(intdiv($cents, 100), 0, ',', ' ').','.str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT).' €';
    }
}
