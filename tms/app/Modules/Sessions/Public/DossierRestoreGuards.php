<?php

namespace App\Modules\Sessions\Public;

use Closure;

/**
 * What another module refuses before a trashed dossier comes back (the
 * administrator's trash): Admissions refuses a dossier whose candidature is
 * in the trash. A guard returns the French refusal, or null to let it pass.
 *
 * The registry lives in the application container: a fresh application
 * (each test) starts with only what the providers register.
 */
final class DossierRestoreGuards
{
    /** @var array<string, Closure(string): ?string> */
    private array $guards = [];

    /**
     * @param  Closure(string): ?string  $guard  receives the dossier id
     */
    public static function register(string $key, Closure $guard): void
    {
        self::registry()->guards[$key] = $guard;
    }

    /** The first refusal of a guard for the dossier $dossierId, null when none refuses. */
    public static function refusal(string $dossierId): ?string
    {
        foreach (self::registry()->guards as $guard) {
            $refusal = $guard($dossierId);
            if ($refusal !== null) {
                return $refusal;
            }
        }

        return null;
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
