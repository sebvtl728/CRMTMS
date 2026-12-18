<?php

namespace App\Modules\Finance\Public;

use App\Modules\Finance\Invoices\Invoice;
use Closure;
use Throwable;

/**
 * Tells the modules that a piece was validated (an instalment invoice to
 * transmit to the OPCO, say), once the validation is committed: never on a
 * rollback. A listener that fails is reported (report()) and never undoes
 * the validation.
 */
final class ValidatedInvoices
{
    /** @var array<string, Closure(array{id: string, kind: string, dossier_id: ?string, funding_id: ?string, draft_key: ?string, corrected_invoice_id: ?string}): void> */
    private static array $listeners = [];

    /** @param  Closure(array{id: string, kind: string, dossier_id: ?string, funding_id: ?string, draft_key: ?string, corrected_invoice_id: ?string}): void  $listener */
    public static function register(string $name, Closure $listener): void
    {
        self::$listeners[$name] = $listener;
    }

    public static function dispatch(Invoice $piece): void
    {
        $values = [
            'id' => $piece->id,
            'kind' => $piece->kind,
            'dossier_id' => $piece->dossier_id,
            'funding_id' => $piece->funding_id,
            'draft_key' => $piece->draft_key,
            'corrected_invoice_id' => $piece->corrected_invoice_id,
        ];
        foreach (self::$listeners as $listener) {
            try {
                $listener($values);
            } catch (Throwable $e) {
                report($e);
            }
        }
    }

    /** Tests only. */
    public static function flush(): void
    {
        self::$listeners = [];
    }
}
