<?php

use App\Modules\Finance\Invoices\CreditNotes;
use App\Modules\Finance\Invoices\Invoice;
use App\Modules\Finance\Invoices\InvoiceStatus;
use App\Modules\Finance\Invoices\InvoiceValidator;
use App\Modules\Finance\Payments\Payments;
use App\Modules\Finance\Permissions;
use App\Modules\Finance\Plans\BillingPlans;
use App\Modules\Sessions\Attendance\Attendances;
use App\Modules\Sessions\Attendance\Closures;
use App\Modules\Sessions\Dossiers\Dossier;
use App\Modules\Sessions\Dossiers\DossierStatus;
use Carbon\CarbonImmutable;

require_once __DIR__.'/../Sessions/Support/lot2a.php';
require_once __DIR__.'/../Sessions/Support/planning.php';
require_once __DIR__.'/Support/invoices.php';
require_once __DIR__.'/Support/payments.php';

/*
 * « Soldé » (DossierStatus::Settled): a dossier « Facturé » whose
 * validated invoices are all paid (nothing left due on any of them).
 */

beforeEach(function () {
    plSetUp();
    fakeImportDisk();
    $this->travelTo(CarbonImmutable::parse('2026-11-17 10:00', 'Europe/Paris'));
    payGotenberg();
});

/** Prepares and validates the contractor's invoice of the dossier. */
function dsInvoice(Dossier $dossier, $user): Invoice
{
    fiDrafts()->prepare($user, [$dossier->id.'|contractor']);
    $draft = Invoice::query()->where('dossier_id', $dossier->id)->where('status', InvoiceStatus::Draft)->sole();

    return app(InvoiceValidator::class)->validate($draft, $user)->refresh();
}

function dsStatus(Dossier $dossier): DossierStatus
{
    return Dossier::withTrashed()->findOrFail($dossier->id)->effectiveStatus(Dossier::today());
}

it('settles a dossier billed at the end once its invoice is paid, and back', function () {
    $x = fiSeed(opco: false);
    $user = fiManager([Permissions::VALIDATE => null, Permissions::PAYMENTS => null]);
    $invoice = dsInvoice($x['dossier'], $user);
    expect(dsStatus($x['dossier']))->toBe(DossierStatus::Invoiced);

    // A part payment: still « Facturé ».
    $part = payRecord($user, $invoice, 10000);
    expect(dsStatus($x['dossier']))->toBe(DossierStatus::Invoiced);

    // The rest: « Soldé ».
    $rest = payRecord($user, $invoice, $invoice->total_ttc_cents - 10000);
    expect(dsStatus($x['dossier']))->toBe(DossierStatus::Settled);

    // A payment taken back: « Facturé » again.
    app(Payments::class)->delete($user, $rest);
    expect(dsStatus($x['dossier']))->toBe(DossierStatus::Invoiced);

    // Paid again, then changed down: « Facturé ».
    $rest = payRecord($user, $invoice, $invoice->total_ttc_cents - 10000);
    expect(dsStatus($x['dossier']))->toBe(DossierStatus::Settled);
    app(Payments::class)->update($user, $rest, [
        'payer_type' => $invoice->recipient_type, 'payer_id' => $invoice->recipient_id, 'company_id' => $invoice->company_id,
        'received_on' => '2026-11-17', 'amount' => '1,00', 'method_id' => payMethod(), 'reference' => null, 'notes' => null,
        'allocations' => [['invoice_id' => $invoice->id, 'amount' => '1,00']],
    ]);
    expect(dsStatus($x['dossier']))->toBe(DossierStatus::Invoiced);
    expect($part->exists)->toBeTrue();
});

it('takes a settled dossier back to « Réalisé » with a credit note', function () {
    $x = fiSeed(opco: false);
    $user = fiManager([Permissions::VALIDATE => null, Permissions::PAYMENTS => null]);
    $invoice = dsInvoice($x['dossier'], $user);
    payRecord($user, $invoice, $invoice->total_ttc_cents);
    expect(dsStatus($x['dossier']))->toBe(DossierStatus::Settled);

    $credit = app(CreditNotes::class)->create($user, $invoice, null);
    app(InvoiceValidator::class)->validate($credit->refresh(), $user);

    expect(dsStatus($x['dossier']))->toBe(DossierStatus::Done);
});

it('waits for the dossier to be fully invoiced: a monthly dossier with one month paid stays « Réalisé »', function () {
    $dossier = l2Dossier();
    $session = plSession('2026-09-01', '2026-10-31');
    $module = plModule($session);
    $lea = l2Enrol($dossier, $session, makePerson('Durand', ['first_name' => 'Léa']));
    foreach (['2026-09-02', '2026-10-05'] as $day) {
        app(Attendances::class)->record(plSeance($module, $day, '09:00', '12:00'), $lea->id, 'present', null, null);
    }
    app(Closures::class)->close($session->refresh(), '2026-09');
    app(BillingPlans::class)->save($dossier->id, ['rhythm' => 'monthly', 'basis' => 'realised']);
    $user = fiManager([Permissions::VALIDATE => null, Permissions::PAYMENTS => null]);

    $september = dsInvoice($dossier, $user);
    payRecord($user, $september, $september->total_ttc_cents);
    // October is not closed: something is still to invoice.
    expect(dsStatus($dossier))->toBe(DossierStatus::Done);

    app(Closures::class)->close($session->refresh(), '2026-10');
    $october = dsInvoice($dossier, $user);
    expect(dsStatus($dossier))->toBe(DossierStatus::Invoiced);
    payRecord($user, $october, $october->total_ttc_cents);
    expect(dsStatus($dossier))->toBe(DossierStatus::Settled);
});
