<?php

namespace App\Modules\Crm\Partners;

use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;
use Brick\Math\RoundingMode;

/**
 * Reads the amounts and rates typed in French (« 1 800,50 », « 12,5 ») into
 * integer cents and basis points, half up; null when empty or not a number.
 */
final class PartnerAmounts
{
    public static function cents(mixed $value): ?int
    {
        return self::scaled($value, 100);
    }

    public static function basisPoints(mixed $value): ?int
    {
        return self::scaled($value, 100);
    }

    public static function isNumber(mixed $value): bool
    {
        return self::decimal($value) !== null;
    }

    private static function scaled(mixed $value, int $factor): ?int
    {
        $decimal = self::decimal($value);

        return $decimal?->multipliedBy($factor)->toScale(0, RoundingMode::HALF_UP)->toInt();
    }

    private static function decimal(mixed $value): ?BigDecimal
    {
        if ($value === null || (! is_string($value) && ! is_int($value) && ! is_float($value))) {
            return null;
        }
        $text = str_replace([' ', "\u{00A0}", "\u{202F}", '€', '%'], '', trim((string) $value));
        $text = str_replace(',', '.', $text);
        if ($text === '' || ! preg_match('/^\d+(\.\d+)?$/', $text)) {
            return null;
        }
        try {
            return BigDecimal::of($text);
        } catch (MathException) {
            return null;
        }
    }
}
