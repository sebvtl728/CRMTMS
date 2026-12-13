<?php

namespace App\Modules\Core\Documents;

use Brick\Math\BigDecimal;

/**
 * The quantity and unit of a line of a quote, dossier or invoice, as
 * shown on pages and PDFs: « 2 stagiaires », « 1,5 jour », never « 2,00 ».
 * French plural from two; « forfait » and unknown units stay as typed.
 * The same rule in resources/js/lib/quantities.ts.
 */
final class Quantities
{
    /** Units that take an « s » in the plural. */
    private const PLURAL = ['stagiaire' => 'stagiaires', 'jour' => 'jours', 'heure' => 'heures', 'session' => 'sessions', 'place' => 'places'];

    /** « 2.00 » → « 2 », « 1.50 » → « 1,5 ». */
    public static function number(string $decimal): string
    {
        $value = str_contains($decimal, '.') ? rtrim(rtrim($decimal, '0'), '.') : $decimal;

        return str_replace('.', ',', $value);
    }

    public static function unit(string $unit, string $quantity): string
    {
        $plural = self::PLURAL[$unit] ?? null;
        if ($plural === null || ! is_numeric($quantity)) {
            return $unit;
        }

        return BigDecimal::of($quantity)->isGreaterThanOrEqualTo(2) ? $plural : $unit;
    }
}
