<?php

use App\Modules\Core\Audit\AuditLog;
use App\Modules\Finance\Payments\Payment;
use App\Modules\Finance\Public\AutomaticPayments;
use Carbon\CarbonImmutable;

require_once __DIR__.'/../Sessions/Support/lot2a.php';
require_once __DIR__.'/../Sessions/Support/planning.php';
require_once __DIR__.'/Support/invoices.php';
require_once __DIR__.'/Support/payments.php';

beforeEach(function () {
    plSetUp();
    fakeImportDisk();
    $this->travelTo(CarbonImmutable::parse('2026-11-17 10:00', 'Europe/Paris'));
});

/** @return array<string, mixed> */
function apData($invoice, int $amount, array $allocations, string $reference = 'VIR-2024124578'): array
{
    return ['payer_organisation_id' => $invoice->recipient_id, 'company_id' => $invoice->company_id, 'received_on' => '2026-11-16',
        'amount_cents' => $amount, 'method_id' => payMethod(), 'reference' => $reference, 'allocations' => $allocations];
}

it('records one transfer settling several invoices, without author', function () {
    [$invoice, , $user] = payInvoice();
    $second = paySecondInvoice($invoice, $user, 5000);

    $r = app(AutomaticPayments::class)->record(apData($invoice, 22143, [
        ['invoice_id' => $invoice->id, 'amount_cents' => 17143], ['invoice_id' => $second->id, 'amount_cents' => 5000],
    ]), 'Synchronisation OPCO');

    $p = Payment::query()->findOrFail($r['id']);
    expect($r['created'])->toBeTrue()->and($r['allocated_cents'])->toBe(22143)
        ->and($p->created_by)->toBeNull()->and($p->updated_by)->toBeNull()->and($p->reference)->toBe('VIR-2024124578')
        ->and((int) $p->allocations()->sum('amount_cents'))->toBe(22143)
        ->and(AuditLog::query()->where('event', 'payment.recorded')->latest('id')->first()->new_values['source'])->toBe('Synchronisation OPCO');
});

it('never records the same transfer twice (a payment typed by hand first)', function () {
    [$invoice, , $user] = payInvoice();
    payRecord($user, $invoice, 17143, ['reference' => 'VIR-2024124578', 'allocations' => [['invoice_id' => $invoice->id, 'amount' => '171,43']]]);

    $r = app(AutomaticPayments::class)->record(apData($invoice, 17143, [['invoice_id' => $invoice->id, 'amount_cents' => 17143]]), 'Synchronisation OPCO');

    expect($r['created'])->toBeFalse()->and(Payment::query()->count())->toBe(1);
});

it('caps an allocation at what is left of the invoice', function () {
    [$invoice, , $user] = payInvoice();
    payRecord($user, $invoice, 10000, ['reference' => 'CHQ-1', 'allocations' => [['invoice_id' => $invoice->id, 'amount' => '100']]]);

    $r = app(AutomaticPayments::class)->record(apData($invoice, 17143, [['invoice_id' => $invoice->id, 'amount_cents' => 17143]]), 'Synchronisation OPCO');

    expect($r['created'])->toBeTrue()->and($r['allocated_cents'])->toBe(7143)
        ->and(Payment::query()->findOrFail($r['id'])->amount_cents)->toBe(17143);
});
