<?php

namespace App\Modules\Catalogue;

use Closure;

/**
 * The trainings whose information meetings ask the Région data of the
 * candidates, besides the ones ticked in the catalogue: a module (Marchés:
 * trainings covered by a live lot of a Région commitment) registers a
 * provider giving their ids, or ALL. Catalogue never knows that module.
 *
 * The registry lives in the application container (a fresh application
 * starts with only what the providers register).
 */
final class RegionDataTrainings
{
    /** Returned by a provider: every training. */
    public const ALL = 'all';

    /** @var array<string, Closure(): (list<string>|string)> */
    private array $providers = [];

    /**
     * @param  string  $name  unique name (module.data), a second registration replaces the first
     * @param  Closure(): (list<string>|string)  $provider  training ids, or ALL
     */
    public static function register(string $name, Closure $provider): void
    {
        self::registry()->providers[$name] = $provider;
    }

    /**
     * Whether a registered provider declares one of these trainings.
     *
     * @param  list<string>  $trainingIds
     */
    public static function declares(array $trainingIds): bool
    {
        if ($trainingIds === []) {
            return false;
        }
        foreach (self::registry()->providers as $provider) {
            $declared = $provider();
            if ($declared === self::ALL || (is_array($declared) && array_intersect($trainingIds, $declared) !== [])) {
                return true;
            }
        }

        return false;
    }

    /**
     * The trainings among $trainingIds a provider declares (funded by the
     * Région: the candidate's answers become compulsory).
     *
     * @param  list<string>  $trainingIds
     * @return list<string>
     */
    public static function declaredAmong(array $trainingIds): array
    {
        $out = [];
        foreach (self::registry()->providers as $provider) {
            $declared = $provider();
            $out = [...$out, ...($declared === self::ALL ? $trainingIds : array_intersect($trainingIds, is_array($declared) ? $declared : []))];
        }

        return array_values(array_unique($out));
    }

    /** Empties the registry (tests). */
    public static function flush(): void
    {
        self::registry()->providers = [];
    }

    private static function registry(): self
    {
        $app = app();
        if (! $app->bound(self::class)) {
            $app->instance(self::class, new self);
        }

        return $app->make(self::class);
    }
}
