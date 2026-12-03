<?php

namespace App\Modules\Finance\Demo;

use App\Modules\Core\Documents\PdfRenderingFailed;
use App\Modules\Core\Platform\Demo\DemoContext;
use App\Modules\Core\References\ReferenceItem;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Finance\Invoices\InvoiceDrafts;
use App\Modules\Finance\Invoices\InvoiceValidator;
use App\Modules\Finance\Invoices\Money;
use App\Modules\Finance\Payments\Balances;
use App\Modules\Finance\Payments\Payments;
use App\Modules\Finance\Plans\BillingPlans;

/**
 * The `finance` contributor of the demo data (after `sessions`): the inter
 * dossier (second of `sessions.dossier_ids`, last month closed with its
 * attendance) billed monthly; the draft of its contractant for last month,
 * validated by the admin account, then settled in full by one payment.
 * Without the PDF engine the validation is rolled back: the draft stays, no
 * payment, and a note says so. Gives `finance.invoice_id` (null when not
 * validated).
 */
final class FinanceDemo
{
    public static function seed(DemoContext $context): void
    {
        $context->set('finance.invoice_id', null);
        /** @var list<string> $dossiers */
        $dossiers = $context->has('sessions.dossier_ids') ? $context->get('sessions.dossier_ids') : [];
        if (count($dossiers) < 2) {
            $context->note('Finance : aucun dossier de formation, facture non créée.');

            return;
        }

        $context->as('admin', function () use ($context, $dossiers): void {
            $admin = $context->user('admin');
            app(BillingPlans::class)->save($dossiers[1], ['rhythm' => BillingPlans::MONTHLY, 'basis' => BillingPlans::REALISED]);
            $draft = app(InvoiceDrafts::class)->manual($admin, $dossiers[1], 'contractor');
            try {
                $invoice = app(InvoiceValidator::class)->validate($draft, $admin);
            } catch (PdfRenderingFailed) {
                $context->note('Finance : moteur PDF indisponible, facture laissée en brouillon, aucun règlement.');

                return;
            }
            $context->set('finance.invoice_id', $invoice->id);

            $amount = Money::input($invoice->total_ttc_cents);
            app(Payments::class)->record($admin, [
                'payer_type' => $invoice->recipient_type, 'payer_id' => $invoice->recipient_id, 'company_id' => $invoice->company_id,
                'received_on' => Balances::today(), 'amount' => $amount,
                'method_id' => ReferenceItem::query()->where('list', ReferenceList::PaymentMethod)->where('is_active', true)->orderBy('position')->value('id'),
                'reference' => 'VIR-DEMO-001', 'notes' => null,
                'allocations' => [['invoice_id' => $invoice->id, 'amount' => $amount]],
            ]);
        });
    }
}
