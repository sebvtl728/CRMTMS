<?php

namespace App\Modules\Finance\Public;

use Closure;

/**
 * Fundings invoiced elsewhere than on their dossier (Marches M4: the part
 * of a funder invoiced from a public commitment). A module declares a
 * resolver in its boot(): given funding ids, it returns those it invoices,
 * with the mention printed on the dossier (« Facturé au marché n° … »).
 * Finance then leaves their part out of what the dossier owes: never
 * billed to the contractor, never a credit note proposed for an invoice
 * already validated on the dossier.
 */
final class InvoicedElsewhere
{
    /** @var array<string, Closure(list<string>): array<string, string>> */
    private static array $resolvers = [];

    /** @param  Closure(list<string>): array<string, string>  $resolver  funding id => mention */
    public static function register(string $name, Closure $resolver): void
    {
        self::$resolvers[$name] = $resolver;
    }

    /**
     * @param  list<string>  $fundingIds
     * @return array<string, string> funding id => mention
     */
    public static function of(array $fundingIds): array
    {
        if ($fundingIds === []) {
            return [];
        }
        $found = [];
        foreach (self::$resolvers as $resolver) {
            $found += $resolver($fundingIds);
        }

        return $found;
    }

    /** Tests only. */
    public static function flush(): void
    {
        self::$resolvers = [];
    }
}
