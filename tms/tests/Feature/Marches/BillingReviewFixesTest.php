<?php

use App\Modules\Finance\Invoices\Invoice;
use App\Modules\Finance\Invoices\InvoiceLine;
use App\Modules\Finance\Invoices\InvoiceStatus;
use App\Modules\Finance\Public\CommitmentInvoices;
use App\Modules\Marches\Billing\CommitmentBilling;
use App\Modules\Marches\Billing\InstallmentWriter;
use App\Modules\Marches\Commitments\CommitmentFundingLink;
use App\Modules\Marches\Commitments\CommitmentWriter;
use App\Modules\Sessions\Enrolments\Enrolment;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

require_once __DIR__.'/Support/marches.php';
require_once __DIR__.'/../Finance/Support/free.php';
require_once __DIR__.'/Support/billing.php';

beforeEach(function () {
    mkSetUp();
    frGotenberg();
    $this->travelTo(CarbonImmutable::parse('2027-03-15 10:00', 'Europe/Paris'));
});

/** A dossier invoice to the buyer for $fundingId, validated before the funding was billed at the market. */
function rfDossierInvoice(string $fundingId, string $dossierId, string $buyerId, int $cents): void
{
    Invoice::query()->forceCreate([
        'company_id' => frCompany()->id, 'kind' => Invoice::INVOICE, 'status' => InvoiceStatus::Validated, 'origin' => Invoice::ORIGIN_DOSSIER,
        'number' => 'F-2027-'.random_int(10000, 99999), 'dossier_id' => $dossierId, 'funding_id' => $fundingId,
        'recipient_type' => 'organisation', 'recipient_id' => $buyerId, 'issued_on' => '2027-02-01',
        'rhythm' => 'monthly', 'basis' => 'realised', 'total_ht_cents' => $cents, 'total_vat_cents' => 0, 'total_ttc_cents' => $cents,
    ]);
}

it('does not bill again at the market a funding already invoiced on its dossier (C1)', function () {
    [$c, $lot, , $lea] = cbSeed();
    $funding = CommitmentFundingLink::query()->where('lot_id', $lot->id)->value('funding_id');
    rfDossierInvoice($funding, Enrolment::query()->findOrFail($lea)->dossier_id, $c->buyer_organisation_id, 69375);

    $preview = app(CommitmentBilling::class)->preview($c, ['kind' => 'period', 'from' => '2027-01', 'to' => '2027-01']);

    expect($preview['invoices'])->toBe([])
        ->and(implode(' ', $preview['warnings']))->toContain('déjà facturé sur son dossier');
});

it('keeps the billing company when the commitment form does not send it (I1)', function () {
    [$c] = cbSeed();
    $company = $c->company_id;
    $data = [...mkData(), 'reference' => $c->reference, 'billing_mode_id' => $c->billing_mode_id];
    unset($data['company_id']);

    expect(app(CommitmentWriter::class)->update($c, $data, admin())->company_id)->toBe($company);
});

it('puts the sign of a lowered session on the unit price, never on the quantity (I2)', function () {
    [$c, $lot, $session] = cbSeed();
    // January of the session already settled for more than realised (50 h): a line of -12 h 30.
    bqSettle($c, "lot:{$lot->id}:session:{$session->id}:hours", 3000, 'period:2026-12:2026-12:lot:'.$lot->id);
    $other = plSession('2027-01-01', '2027-03-31');
    $seances = array_map(fn (string $d) => plSeance(plModule($other), $d, '09:00', '21:30'), ['2027-01-19', '2027-01-20', '2027-01-21', '2027-01-22']);
    [$tom] = bqFunded($c, $lot, $other, ['Tom']);
    cnPresent($seances, $tom);
    bqClose($other, '2027-01');

    $draft = app(CommitmentBilling::class)->draft($c, ['kind' => 'period', 'from' => '2027-01', 'to' => '2027-01'], admin())[0];
    $negative = InvoiceLine::query()->where('invoice_id', $draft['id'])->where('total_ht_cents', '<', 0)->firstOrFail();

    expect((string) $negative->quantity)->toBe('12.50')
        ->and($negative->unit_price_cents)->toBe(-1850)
        ->and($negative->match_quantity)->toBe(-750);
});

it('refuses a second balance while the first is a draft, and an instalment while the balance is a draft (I3)', function () {
    [$c] = cbSeed('Avance – acomptes – solde');
    $c->forceFill(['max_amount' => '1000.00'])->save();
    app(InstallmentWriter::class)->save($c, [['label' => 'Avance', 'due_on' => '2027-01-10', 'amount' => '500,00'], ['label' => 'Acompte', 'due_on' => '2027-02-10', 'amount' => '300,00']], admin());
    $installments = $c->installments()->orderBy('position')->get();
    foreach ($installments as $installment) {
        cbValidate(app(CommitmentBilling::class)->draft($c, ['kind' => 'installment', 'installment_id' => $installment->id], admin())[0]);
    }
    app(CommitmentBilling::class)->draft($c, ['kind' => 'balance'], admin());

    expect(fn () => app(CommitmentBilling::class)->draft($c, ['kind' => 'balance'], admin()))->toThrow(ValidationException::class)
        ->and(Invoice::query()->where('commitment_id', $c->id)->where('kind', Invoice::CREDIT_NOTE)->count())->toBe(1);
});

it('refuses an instalment draft while the balance is a draft (I3)', function () {
    [$c] = cbSeed('Avance – acomptes – solde');
    $c->forceFill(['max_amount' => '1000.00'])->save();
    app(InstallmentWriter::class)->save($c, [['label' => 'Avance', 'due_on' => '2027-01-10', 'amount' => '100,00']], admin());
    app(CommitmentBilling::class)->draft($c, ['kind' => 'balance'], admin());

    expect(fn () => app(CommitmentBilling::class)->draft($c, ['kind' => 'installment', 'installment_id' => $c->installments()->value('id')], admin()))
        ->toThrow(ValidationException::class, 'Un brouillon de solde est ouvert');
});

it('computes the balance from the hours of closed months only (I4)', function () {
    [$c, , $session, $lea] = cbSeed('Avance – acomptes – solde');
    $c->forceFill(['max_amount' => '5000.00'])->save();
    // February: open month, not counted.
    cnPresent([plSeance(plModule($session), '2027-02-10', '09:00', '21:30')], Enrolment::query()->findOrFail($lea));

    $preview = app(CommitmentBilling::class)->preview($c, ['kind' => 'balance']);

    expect($preview['invoices'][0]['total_ht_cents'])->toBe(69375)
        ->and(implode(' ', $preview['warnings']))->toContain('Mois non clôturé');
});

it('counts a flat lot once in the balance (I4)', function () {
    [$c] = cbSeed('Avance – acomptes – solde', 'Forfait', '1000,00');
    $c->forceFill(['max_amount' => '5000.00'])->save();

    expect(app(CommitmentBilling::class)->preview($c, ['kind' => 'balance'])['invoices'][0]['total_ht_cents'])->toBe(100000);
});

it('starts the period at the first month whose hours were left unbilled (M2)', function () {
    [$c, $lot] = cbSeed();

    // January closed and never billed: billing February carries it, and says so.
    $invoice = app(CommitmentBilling::class)->preview($c, ['kind' => 'period', 'from' => '2027-02', 'to' => '2027-02'])['invoices'][0];

    expect($invoice['label'])->toBe('Marché n° 2026-FOR-012 – lot 1 – janvier 2027 à février 2027')
        ->and($invoice['period_from'])->toBe('2027-01-01')
        ->and($invoice['draft_key'])->toBe("period:2027-01:2027-02:lot:{$lot->id}")
        ->and($invoice['total_ht_cents'])->toBe(69375);
});

it('refuses a period ending after the current month (M6)', function () {
    [$c] = cbSeed();

    expect(fn () => app(CommitmentBilling::class)->preview($c, ['kind' => 'period', 'from' => '2027-03', 'to' => '2027-04']))
        ->toThrow(ValidationException::class, 'La période ne peut pas dépasser le mois en cours.');
});

it('bills an instalment again once its invoice is fully credited (M3)', function () {
    [$c] = cbSeed('Avance – acomptes – solde');
    $c->forceFill(['max_amount' => '1000.00'])->save();
    app(InstallmentWriter::class)->save($c, [['label' => 'Avance', 'due_on' => '2027-01-10', 'amount' => '500,00']], admin());
    $installment = $c->installments()->firstOrFail();
    $invoice = cbValidate(app(CommitmentBilling::class)->draft($c, ['kind' => 'installment', 'installment_id' => $installment->id], admin())[0]);
    cbValidate(app(CommitmentInvoices::class)->creditDraft(admin(), $invoice->id, 50000, 'Avoir avance'));

    expect(InstallmentWriter::invoiced($c, [$installment->id => $installment]))->toBe([])
        ->and(app(CommitmentBilling::class)->draft($c, ['kind' => 'installment', 'installment_id' => $installment->id], admin()))->toHaveCount(1);
});

it('says why nothing is billed: a lot without pricing unit, a balance already reached (M5)', function () {
    [$c, $lot] = cbSeed();
    $lot->forceFill(['pricing_unit_id' => null])->save();
    expect(implode(' ', app(CommitmentBilling::class)->preview($c, ['kind' => 'period', 'from' => '2027-01', 'to' => '2027-01'])['warnings']))
        ->toContain('Lot 1 sans unité de prix : non facturé.');

    [$s] = cbSeed('Avance – acomptes – solde', reference: '2026-FOR-099');
    $s->forceFill(['max_amount' => '1000.00'])->save();
    app(InstallmentWriter::class)->save($s, [['label' => 'Avance', 'due_on' => '2027-01-10', 'amount' => '693,75']], admin());
    cbValidate(app(CommitmentBilling::class)->draft($s, ['kind' => 'installment', 'installment_id' => $s->installments()->value('id')], admin())[0]);

    expect(fn () => app(CommitmentBilling::class)->draft($s, ['kind' => 'balance'], admin()))
        ->toThrow(ValidationException::class, 'Le solde est nul : tout le consommé est déjà facturé.');
});
