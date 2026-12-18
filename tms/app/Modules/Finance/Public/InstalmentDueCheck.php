<?php

namespace App\Modules\Finance\Public;

use App\Modules\Finance\Invoices\Invoice;
use Closure;

/**
 * The check of an instalment invoice at its validation: the module that
 * follows the funder's schedule (Opco) re-reads, under the lock of the
 * draft, whether the instalment may still be invoiced, and throws (409)
 * otherwise. Called by InvoiceValidator after the billing plan's lock,
 * before any number is taken.
 */
final class InstalmentDueCheck
{
    /** @var array<string, Closure(array{id: string, dossier_id: string, funding_id: string, draft_key: string, total_ttc_cents: int, lines: list<array{match_key: ?string, total_ht_cents: int}>}): void> */
    private static array $checks = [];

    /** @param  Closure(array{id: string, dossier_id: string, funding_id: string, draft_key: string, total_ttc_cents: int, lines: list<array{match_key: ?string, total_ht_cents: int}>}): void  $check */
    public static function register(string $name, Closure $check): void
    {
        self::$checks[$name] = $check;
    }

    /** The draft is handed over as plain values: the module never names Finance's models. */
    public static function run(Invoice $draft): void
    {
        if (self::$checks === []) {
            return;
        }
        $values = [
            'id' => $draft->id,
            'dossier_id' => (string) $draft->dossier_id,
            'funding_id' => (string) $draft->funding_id,
            'draft_key' => (string) $draft->draft_key,
            'total_ttc_cents' => $draft->total_ttc_cents,
            'lines' => $draft->lines()->orderBy('position')->get(['match_key', 'total_ht_cents'])
                ->map(fn ($l) => ['match_key' => $l->match_key, 'total_ht_cents' => (int) $l->total_ht_cents])->values()->all(),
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
