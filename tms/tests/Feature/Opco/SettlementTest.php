<?php

use App\Modules\Connectors\Core\ConnectorConfig;
use App\Modules\Connectors\Core\HostPolicy;
use App\Modules\Connectors\Opco\Data\InvoiceStateRow;
use App\Modules\Finance\Invoices\Invoice;
use App\Modules\Finance\Invoices\InvoiceValidator;
use App\Modules\Finance\Payments\Balances;
use App\Modules\Finance\Payments\Payment;
use App\Modules\Finance\Permissions as FinancePermissions;
use App\Modules\Finance\Public\AutomaticPayments;
use App\Modules\Opco\Billing\OpcoInstalmentBilling;
use App\Modules\Opco\Alerts\OpcoAlerts;
use App\Modules\Opco\Models\OpcoConnection;
use App\Modules\Opco\Models\OpcoInstalment;
use App\Modules\Opco\Models\OpcoInvoiceTransmission;
use App\Modules\Opco\Transmission\OpcoSettlements;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

require_once __DIR__.'/Support/opco.php';
require_once __DIR__.'/../Finance/Support/invoices.php';
require_once __DIR__.'/../Finance/Support/payments.php';

beforeEach(function () {
    opSetUp();
    fakeImportDisk();
    Mail::fake();
    $this->travelTo(CarbonImmutable::parse('2027-01-10 10:00', 'Europe/Paris'));
    opIssuer();
    payGotenberg();
    opFakeApi([], [OPCO_API.'/v1/factures' => Http::sequence()
        ->push(['numeroInterneFacture' => 'OPCO-1'], 201)->push(['numeroInterneFacture' => 'OPCO-2'], 201)]);
});
afterEach(fn () => HostPolicy::resolveUsing(null));

/**
 * The two instalments of the dossier invoiced and transmitted (2 500 € and
 * 4 000 €), the configuration paying transfers by « Virement ».
 *
 * @return array{0: Invoice, 1: Invoice, 2: ConnectorConfig}
 */
function seTransmitted(bool $method = true): array
{
    $first = ibLinked();
    OpcoInstalment::query()->where('numero', 2)->update(['opens_on' => '2027-01-06']);
    $validator = app(InvoiceValidator::class);
    $accountant = fiManager([FinancePermissions::VALIDATE => null]);
    $invoices = [];
    foreach ([$first, OpcoInstalment::query()->where('numero', 2)->sole()] as $i) {
        $r = app(OpcoInstalmentBilling::class)->draft(fiManager(), $i);
        $invoices[] = $validator->validate(Invoice::query()->findOrFail($r['id']), $accountant);
    }
    $c = ConnectorConfig::query()->sole();
    if ($method) {
        $c->settings = [...$c->settings, 'payment_method_id' => payMethod()];
        $c->save();
    }

    return [...$invoices, $c];
}

function seRow(Invoice $invoice, string $etat, float $amount, ?string $transfer = null, ?string $on = null, ?string $comment = null): InvoiceStateRow
{
    $number = OpcoInvoiceTransmission::query()->where('invoice_id', $invoice->id)->value('numero_interne_facture');

    return InvoiceStateRow::fromApi(['numeroInterneFacture' => $number, 'referenceFactureCFA' => $invoice->number, 'montantFacture' => $amount,
        'etatFacture' => $etat, 'referenceVirement' => $transfer, 'dateReglement' => $on, 'commentaire' => $comment]);
}

it('records one payment for a transfer settling two invoices', function () {
    [$a, $b, $c] = seTransmitted();

    $result = app(OpcoSettlements::class)->apply($c, [seRow($a, 'REGLE', 2500, 'VIR-2024124578', '2027-01-08'), seRow($b, 'REGLE', 4000, 'VIR-2024124578', '2027-01-08')]);

    $payment = Payment::query()->sole();
    expect($result)->toBe(['updated' => 2, 'recorded' => 1])
        ->and($payment->amount_cents)->toBe(650000)->and($payment->reference)->toBe('VIR-2024124578')->and($payment->received_on->toDateString())->toBe('2027-01-08')
        ->and(Balances::of([$a->id, $b->id])[$a->id]['remaining_cents'])->toBe(0)
        ->and(OpcoInvoiceTransmission::query()->where('payment_id', $payment->id)->count())->toBe(2)
        ->and(OpcoInvoiceTransmission::query()->where('invoice_id', $a->id)->sole()->paid_cents)->toBe(250000)
        ->and(OpcoInvoiceTransmission::query()->where('invoice_id', $a->id)->sole()->etat)->toBe('REGLE');

    app(OpcoSettlements::class)->apply($c, [seRow($a, 'REGLE', 2500, 'VIR-2024124578', '2027-01-08')]);
    expect(Payment::query()->count())->toBe(1);
});

it('records the amount received and leaves the difference due', function () {
    [$a, , $c] = seTransmitted();

    app(OpcoSettlements::class)->apply($c, [seRow($a, 'REGLE', 2400, 'VIR-9', '2027-01-08')]);

    expect(OpcoInvoiceTransmission::query()->where('invoice_id', $a->id)->sole()->paid_cents)->toBe(240000)
        ->and(Balances::of([$a->id])[$a->id]['remaining_cents'])->toBe(10000);
});

it('does not double a payment typed by hand with the same transfer reference', function () {
    [$a, , $c] = seTransmitted();
    $hand = app(AutomaticPayments::class)->record(['payer_organisation_id' => $a->recipient_id, 'company_id' => $a->company_id, 'received_on' => '2027-01-08',
        'amount_cents' => 250000, 'method_id' => payMethod(), 'reference' => 'VIR-7', 'allocations' => []], 'Saisie');

    $result = app(OpcoSettlements::class)->apply($c, [seRow($a, 'REGLE', 2500, 'VIR-7', '2027-01-08')]);

    expect($result['recorded'])->toBe(0)->and(Payment::query()->count())->toBe(1)
        ->and(OpcoInvoiceTransmission::query()->where('invoice_id', $a->id)->sole()->payment_id)->toBe($hand['id']);
});

it('follows the other states without any payment', function () {
    [$a, $b, $c] = seTransmitted();

    app(OpcoSettlements::class)->apply($c, [seRow($a, 'BLOQUE', 2500, comment: 'Pièce manquante'), seRow($b, 'EN_COURS_REGLEMENT', 4000)]);

    $t = OpcoInvoiceTransmission::query()->where('invoice_id', $a->id)->sole();
    expect($t->etat)->toBe('BLOQUE')->and($t->opco_comment)->toBe('Pièce manquante')
        ->and(OpcoInvoiceTransmission::query()->where('invoice_id', $b->id)->sole()->etat)->toBe('EN_COURS_REGLEMENT')
        ->and(Payment::query()->count())->toBe(0);
});

it('asks for the payment method before recording a transfer', function () {
    [$a, , $c] = seTransmitted(method: false);

    app(OpcoSettlements::class)->apply($c, [seRow($a, 'REGLE', 2500, 'VIR-1', '2027-01-08')]);

    expect(Payment::query()->count())->toBe(0)->and(OpcoInvoiceTransmission::query()->where('invoice_id', $a->id)->sole()->etat)->toBe('REGLE')
        ->and(OpcoConnection::query()->sole()->last_error)->toBe('Choisissez le mode de règlement des virements dans le connecteur.');
});

it('ignores the invoices of another configuration', function () {
    [$a] = seTransmitted();
    $other = opcoConfig(key: 'opco_akto');

    expect(app(OpcoSettlements::class)->apply($other, [seRow($a, 'REGLE', 2500, 'VIR-1', '2027-01-08')]))->toBe(['updated' => 0, 'recorded' => 0])
        ->and(OpcoInvoiceTransmission::query()->where('invoice_id', $a->id)->sole()->etat)->toBe('TRANSMIS');
});

it('matches a state row by the OPCO number of the invoice, not by our number alone', function () {
    [$a, , $c] = seTransmitted();
    $row = InvoiceStateRow::fromApi(['numeroInterneFacture' => 'OPCO-1', 'referenceFactureCFA' => 'F-AUTRE-SOCIETE', 'montantFacture' => 2500, 'etatFacture' => 'BLOQUE']);

    expect(app(OpcoSettlements::class)->apply($c, [$row])['updated'])->toBe(1)
        ->and(OpcoInvoiceTransmission::query()->where('invoice_id', $a->id)->sole()->etat)->toBe('BLOQUE');
});

it('adds an invoice reported later on the same transfer to its payment', function () {
    [$a, $b, $c] = seTransmitted();
    app(OpcoSettlements::class)->apply($c, [seRow($a, 'REGLE', 2500, 'VIR-5', '2027-01-08')]);

    app(OpcoSettlements::class)->apply($c, [seRow($b, 'REGLE', 4000, 'VIR-5', '2027-01-08')]);

    $payment = Payment::query()->sole();
    $balances = Balances::of([$a->id, $b->id]);
    expect($payment->amount_cents)->toBe(650000)
        ->and($balances[$a->id]['remaining_cents'])->toBe(0)->and($balances[$b->id]['remaining_cents'])->toBe(0)
        ->and(OpcoInvoiceTransmission::query()->where('invoice_id', $b->id)->sole()->payment_id)->toBe($payment->id);
});

it('never marks paid an invoice a hand-typed transfer cannot cover, and alerts', function () {
    [$a, $b, $c] = seTransmitted();
    app(AutomaticPayments::class)->record(['payer_organisation_id' => $a->recipient_id, 'company_id' => $a->company_id, 'received_on' => '2027-01-08',
        'amount_cents' => 250000, 'method_id' => payMethod(), 'reference' => 'VIR-6', 'allocations' => [['invoice_id' => $a->id, 'amount_cents' => 250000]]], 'Saisie');

    app(OpcoSettlements::class)->apply($c, [seRow($a, 'REGLE', 2500, 'VIR-6', '2027-01-08'), seRow($b, 'REGLE', 4000, 'VIR-6', '2027-01-08')]);

    $tb = OpcoInvoiceTransmission::query()->where('invoice_id', $b->id)->sole();
    expect($tb->payment_id)->toBeNull()->and(Balances::of([$b->id])[$b->id]['remaining_cents'])->toBe(400000)
        ->and(OpcoAlerts::for([$tb->opco_dossier_id])[$tb->opco_dossier_id])->toContain("Règlement de la facture {$b->number} non enregistré : vérifiez le virement VIR-6 dans Finance");
});

it('keeps a settled invoice to record until its payment is recorded', function () {
    [$a, , $c] = seTransmitted(method: false);
    app(OpcoSettlements::class)->apply($c, [seRow($a, 'REGLE', 2500, 'VIR-1', '2027-01-08')]);
    expect(app(OpcoSettlements::class)->unrecorded($c))->toBeTrue();

    $c->settings = [...$c->settings, 'payment_method_id' => payMethod()];
    $c->save();
    app(OpcoSettlements::class)->apply($c, []);

    expect(Payment::query()->sole()->amount_cents)->toBe(250000)
        ->and(app(OpcoSettlements::class)->unrecorded($c))->toBeFalse();
});
