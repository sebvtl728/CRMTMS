<?php

namespace App\Modules\Finance\Public;

use App\Modules\Finance\Invoices\Invoice;
use Closure;

/**
 * The check of a commitment invoice at its validation (Marches M4): the
 * module that computed it re-reads what is still due under the lock of the
 * draft, and throws (409) when another invoice settled the same quantities
 * since. Called by InvoiceValidator for an invoice of origin « commitment »,
 * before any number is taken.
 */
final class CommitmentDueCheck
{
    /** @var array<string, Closure(array{id: string, commitment_id: string, period_to: ?string, lines: list<array{match_key: ?string, match_quantity: ?int, cotraitant_id: ?string}>}): void> */
    private static array $checks = [];

    /** @param  Closure(array{id: string, commitment_id: string, period_to: ?string, lines: list<array{match_key: ?string, match_quantity: ?int, cotraitant_id: ?string}>}): void  $check */
    public static function register(string $name, Closure $check): void
    {
        self::$checks[$name] = $check;
    }

    /** The draft is handed over as plain values: the module checking it never names Finance's models. */
    public static function run(Invoice $draft): void
    {
        if (self::$checks === []) {
            return;
        }
        $values = [
            'id' => $draft->id,
            'commitment_id' => (string) $draft->commitment_id,
            'period_to' => $draft->period_to?->toDateString(),
            'lines' => $draft->lines()->get(['match_key', 'match_quantity', 'cotraitant_id'])
                ->map(fn ($l) => ['match_key' => $l->match_key, 'match_quantity' => $l->match_quantity, 'cotraitant_id' => $l->cotraitant_id])->values()->all(),
        ];
        foreach (self::$checks as $check) {
            $check($values);
        }
    }

    /** Tests only. */
    public static function flush(): void
    {
        self::$checks = [];
    }
}
