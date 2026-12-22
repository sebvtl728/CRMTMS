<?php

namespace App\Modules\Sessions\Public;

use App\Modules\Core\Users\User;
use Closure;

/**
 * Registry of the pieces of the archive of a session: each module declares
 * the families it owns (it reads its own tables and applies its own rights
 * to the viewer), Sessions never reads theirs. The check on the session page
 * and the ZIP both come from here. A family must be computed in a number of
 * queries independent of the number of trainees; its files may cost more.
 */
final class ArchivePieces
{
    /** @var array<string, Closure(string, User): list<ArchiveFamily>> */
    private array $providers = [];

    /** @param  Closure(string, User): list<ArchiveFamily>  $provider  session id, viewer */
    public static function register(string $key, Closure $provider): void
    {
        self::registry()->providers[$key] = $provider;
    }

    /** @return list<ArchiveFamily> in the order of their folders */
    public static function for(string $sessionId, User $viewer): array
    {
        $families = array_merge(...array_values(array_map(fn (Closure $p) => $p($sessionId, $viewer), self::registry()->providers)) ?: [[]]);
        usort($families, fn (ArchiveFamily $a, ArchiveFamily $b) => strcmp($a->folder, $b->folder));

        return $families;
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
