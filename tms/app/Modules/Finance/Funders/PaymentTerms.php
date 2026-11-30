<?php

namespace App\Modules\Finance\Funders;

use App\Modules\Core\Companies\Company;
use App\Modules\Finance\Invoices\Invoice;

/**
 * The payment terms of an invoice (spec 2026-11-30 § 3): those of its
 * recipient when it is a funder with rules giving a delay, otherwise the
 * issuing company's. Read at validation (due date) and by the PDF.
 */
final class PaymentTerms
{
    public static function days(Invoice $invoice, Company $company): int
    {
        if ($invoice->recipient_type === 'organisation') {
            $days = FunderProfiles::of($invoice->recipient_id)?->payment_terms_days;
            if ($days !== null) {
                return $days;
            }
        }

        return (int) $company->payment_terms_days;
    }
}
