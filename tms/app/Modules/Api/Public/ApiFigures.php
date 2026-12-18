<?php

namespace App\Modules\Api\Public;

use Carbon\CarbonImmutable;
use Closure;

/**
 * The indicators of GET /api/v1/chiffres (function figures.read): each
 * module declares its own in boot(); Api never reads their tables. Counts
 * and rates only: never an amount, never a name.
 */
final class ApiFigures
{
    public const UNITS = ['nombre', 'pourcent'];

    /** @var array<string, array{label: string, unit: string, compute: Closure}> */
    private static array $figures = [];

    /**
     * @param  Closure(CarbonImmutable $from, CarbonImmutable $to, ?string $dasId): array{valeur: int|float|null, detail?: list<array{libelle: string, valeur: int|float}>}  $compute
     */
    public static function register(string $key, string $label, string $unit, Closure $compute): void
    {
        if (! in_array($unit, self::UNITS, true)) {
            throw new \InvalidArgumentException("Unité inconnue : {$unit}");
        }
        self::$figures[$key] = ['label' => $label, 'unit' => $unit, 'compute' => $compute];
    }

    /** @return array<string, array{label: string, unit: string, compute: Closure}> */
    public static function all(): array
    {
        return self::$figures;
    }
}
