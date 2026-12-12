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
    /** @var list<Closure(Invoice): void> */
    private static array $checks = [];

    /** @param  Closure(Invoice): void  $check */
    public static function register(Closure $check): void
    {
        self::$checks[] = $check;
    }

    public static function run(Invoice $draft): void
    {
        foreach (self::$checks as $check) {
            $check($draft);
        }
    }

    /** Tests only. */
    public static function flush(): void
    {
        self::$checks = [];
    }
}
