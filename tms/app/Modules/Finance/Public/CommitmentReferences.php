<?php

namespace App\Modules\Finance\Public;

use Closure;

/**
 * The buyer's reference of a dossier invoice of a funding attached to a
 * public commitment billed per dossier (Marches M4): the order or market
 * number (Chorus Pro « n° d'engagement ») and the mention printed on the
 * invoice. The resolver answers null for a funding it does not know.
 */
final class CommitmentReferences
{
    /** @var array<string, Closure(string): (array{buyer_reference: string, label: string}|null)> */
    private static array $resolvers = [];

    /** @param  Closure(string): (array{buyer_reference: string, label: string}|null)  $resolver */
    public static function register(string $name, Closure $resolver): void
    {
        self::$resolvers[$name] = $resolver;
    }

    /** @return array{buyer_reference: string, label: string}|null */
    public static function of(string $fundingId): ?array
    {
        foreach (self::$resolvers as $resolver) {
            $found = $resolver($fundingId);
            if ($found !== null) {
                return $found;
            }
        }

        return null;
    }

    /** Tests only. */
    public static function flush(): void
    {
        self::$resolvers = [];
    }
}
