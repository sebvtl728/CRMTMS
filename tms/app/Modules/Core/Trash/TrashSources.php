<?php

namespace App\Modules\Core\Trash;

use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Registry of the trash sources (spec 2026-12-06 § 6.1): Core never imports
 * a module, each module declares its types in its boot().
 */
final class TrashSources
{
    /** @var array<string, TrashSource> */
    private static array $sources = [];

    public static function register(TrashSource $source): void
    {
        self::$sources[$source->key] = $source;
    }

    /** @return array<string, TrashSource> */
    public static function all(): array
    {
        return self::$sources;
    }

    public static function get(string $key): TrashSource
    {
        return self::$sources[$key] ?? throw new NotFoundHttpException;
    }

    /** Tests only. */
    public static function reset(): void
    {
        self::$sources = [];
    }
}
