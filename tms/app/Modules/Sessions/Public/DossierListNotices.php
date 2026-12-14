<?php

namespace App\Modules\Sessions\Public;

use App\Modules\Core\Users\User;
use Closure;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Banners other modules show above the dossier list (Admissions: the
 * admitted candidates whose dossier is still to create), declared in their
 * boot: each closure returns, for the viewer, a text and a link (and, when
 * it has some, rows shown in orange at the head of the list: label, detail,
 * link), or null when there is nothing to say. A failing one is left out of
 * the page.
 */
final class DossierListNotices
{
    /** @var array<string, Closure(User): ?array{text: string, href: string, rows?: list<array{label: string, detail: ?string, href: string}>}> */
    private array $notices = [];

    /**
     * @param  Closure(User): ?array{text: string, href: string, rows?: list<array{label: string, detail: ?string, href: string}>}  $notice
     */
    public static function register(string $key, Closure $notice): void
    {
        self::registry()->notices[$key] = $notice;
    }

    /** @return list<array{key: string, text: string, href: string, rows: list<array{label: string, detail: ?string, href: string}>}> */
    public static function for(User $viewer): array
    {
        $out = [];
        foreach (self::registry()->notices as $key => $notice) {
            try {
                $found = $notice($viewer);
            } catch (Throwable $e) {
                Log::warning('Dossier list notice failed.', ['notice' => $key, 'error' => $e::class]);
                $found = null;
            }
            if ($found !== null) {
                $out[] = ['key' => $key, 'text' => $found['text'], 'href' => $found['href'], 'rows' => $found['rows'] ?? []];
            }
        }

        return $out;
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
