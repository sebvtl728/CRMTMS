<?php

namespace App\Modules\Crm\Public;

use App\Modules\Core\Users\User;
use Closure;

/**
 * Blocks other modules add to the page of an opportunity (« Appel d'offres »
 * of the Marchés module…), without the CRM knowing them: each registers a
 * closure receiving the id of the opportunity and the viewer, returning its
 * block (title, component, props) or null. The page looks the component up in
 * resources/js/components/crm/opportunity-blocks.tsx.
 */
final class OpportunityBlocks
{
    /** @var array<string, Closure(string, User): (array{title: string, component: string, props: array<string, mixed>}|null)> */
    private array $blocks = [];

    /**
     * @param  Closure(string, User): (array{title: string, component: string, props: array<string, mixed>}|null)  $block
     */
    public static function register(string $key, Closure $block): void
    {
        self::registry()->blocks[$key] = $block;
    }

    /**
     * @return list<array{key: string, title: string, component: string, props: array<string, mixed>}>
     */
    public static function for(string $opportunityId, User $viewer): array
    {
        $blocks = [];
        foreach (self::registry()->blocks as $key => $block) {
            $data = $block($opportunityId, $viewer);
            if ($data !== null) {
                $blocks[] = ['key' => $key, ...$data];
            }
        }

        return $blocks;
    }

    /** Tests: forget the declared blocks. */
    public static function flush(): void
    {
        self::registry()->blocks = [];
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
