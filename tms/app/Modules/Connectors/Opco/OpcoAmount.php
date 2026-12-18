<?php

namespace App\Modules\Connectors\Opco;

use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;
use Brick\Math\RoundingMode;
use InvalidArgumentException;

/**
 * The only place where the decimals of the OPCO API meet the cents of
 * Octopus: exact conversion, never a rounding (more than two decimals is an
 * error), never a float on the way out.
 */
final class OpcoAmount
{
    public static function cents(int|float|string $value): int
    {
        try {
            return BigDecimal::of(is_float($value) ? self::floatText($value) : (string) $value)
                ->toScale(2, RoundingMode::UNNECESSARY)->getUnscaledValue()->toInt();
        } catch (MathException) {
            throw new InvalidArgumentException('Montant OPCO illisible : '.(string) $value.'.');
        }
    }

    /** "1000.50" for 100050. */
    public static function decimal(int $cents): string
    {
        return (string) BigDecimal::ofUnscaledValue($cents, 2);
    }

    private static function floatText(float $value): string
    {
        if (! is_finite($value)) {
            throw new InvalidArgumentException('Montant OPCO illisible.');
        }
        // Shortest round-trip text of the JSON number (PHP 8: precision -1).
        $text = var_export($value, true);

        return str_contains($text, 'E') ? sprintf('%.10F', $value) : $text;
    }
}
