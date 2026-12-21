<?php

namespace App\Modules\Sessions\Public;

use Closure;

/**
 * Papers other modules already sent with the dates of a session
 * (Documents: conventions, convocations…), without Sessions knowing them:
 * each registers a closure giving, for a session, what was sent and how
 * many (« 2 convocations »), never a name nor a number. Read when the end
 * of the session moves (Planning\SessionEnd).
 */
final class SentPapers
{
    /** @var array<string, Closure(string): list<string>> */
    private array $papers = [];

    /**
     * @param  Closure(string): list<string>  $sent  id of the session => labels
     */
    public static function register(string $key, Closure $sent): void
    {
        self::registry()->papers[$key] = $sent;
    }

    /** @return list<string> */
    public static function of(string $sessionId): array
    {
        $labels = [];
        foreach (self::registry()->papers as $sent) {
            $labels = [...$labels, ...$sent($sessionId)];
        }

        return $labels;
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
