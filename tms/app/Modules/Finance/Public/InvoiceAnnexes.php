<?php

namespace App\Modules\Finance\Public;

use Closure;

/**
 * Annexes printed after a commitment invoice, in the same PDF (Marches M4
 * § 5.4: the trainees and the hours of each line): rendered with the piece,
 * archived with it and covered by its pdf_sha256. The module that billed
 * the commitment gives the sections from plain values of the piece.
 *
 * @phpstan-type Piece array{id: string, commitment_id: string, period_from: ?string, period_to: ?string, lines: list<array{label: string, match_key: ?string, match_quantity: ?int}>}
 * @phpstan-type Section array{title: string, columns: list<string>, rows: list<list<string>>}
 */
final class InvoiceAnnexes
{
    /** @var array<string, Closure(Piece): list<Section>> */
    private static array $resolvers = [];

    /** @param  Closure(Piece): list<Section>  $resolver */
    public static function register(string $name, Closure $resolver): void
    {
        self::$resolvers[$name] = $resolver;
    }

    /**
     * @param  Piece  $piece
     * @return list<Section>
     */
    public static function of(array $piece): array
    {
        $sections = [];
        foreach (self::$resolvers as $resolver) {
            array_push($sections, ...$resolver($piece));
        }

        return $sections;
    }

    /** Tests only. */
    public static function flush(): void
    {
        self::$resolvers = [];
    }
}
