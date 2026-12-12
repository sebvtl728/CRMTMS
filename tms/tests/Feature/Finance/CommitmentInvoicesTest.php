<?php

use App\Exceptions\UserFacingHttpException;
use App\Modules\Core\Access\AccessScope;
use App\Modules\Crm\Organisations\Organisation;
use App\Modules\Finance\Invoices\CreditNotes;
use App\Modules\Finance\Invoices\Invoice;
use App\Modules\Finance\Invoices\InvoiceLine;
use App\Modules\Finance\Invoices\InvoiceValidator;
use App\Modules\Finance\Public\CommitmentDueCheck;
use App\Modules\Finance\Public\CommitmentInvoices;
use App\Modules\Finance\Public\CommitmentReferences;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

require_once __DIR__.'/../Sessions/Support/lot2a.php';
require_once __DIR__.'/../Sessions/Support/planning.php';
require_once __DIR__.'/Support/free.php';
require_once __DIR__.'/Support/invoices.php';

beforeEach(function () {
    plSetUp();
    fakeImportDisk();
    frGotenberg();
    $this->travelTo(CarbonImmutable::parse('2027-02-10 10:00', 'Europe/Paris'));
    // Finance alone: random commitment ids, no check of Marches.
    CommitmentDueCheck::flush();
    CommitmentReferences::flush();
});

afterEach(function () {
    CommitmentDueCheck::flush();
    CommitmentReferences::flush();
});

/** @return array{0: array{id: string, url: string}, 1: string} a commitment draft of 37 h 30 at 18,50 €/h, and the commitment id */
function ciDraft(?string $commitment = null, string $key = 'period:2027-01:2027-01:lot:1'): array
{
    $commitment ??= (string) Str::uuid7();
    $region = Organisation::query()->firstWhere('name', 'Région Pays de la Loire') ?? frRegion();
    $draft = app(CommitmentInvoices::class)->draft(frAccountant(), [
        'commitment_id' => $commitment, 'company_id' => frCompany()->id, 'recipient_id' => $region->id,
        'buyer_reference' => 'BC-2027-04', 'service_code' => 'FORMATION', 'commitment_label' => 'Marché n° 2026-12 – lot 1 – janvier 2027',
        'period_from' => '2027-01-01', 'period_to' => '2027-01-31', 'draft_key' => $key,
    ], [[
        'label' => 'Lot 1 – S-2027-0001', 'description' => null, 'quantity' => '37.50', 'unit' => 'heure', 'unit_price_cents' => 1850,
        'vat_rate' => '0.00', 'match_key' => 'lot:1:session:a:hours', 'match_quantity' => 2250, 'cotraitant_id' => null,
    ]]);

    return [$draft, $commitment];
}

it('creates a commitment draft with its header, lines and totals', function () {
    [$draft, $commitment] = ciDraft();
    $invoice = Invoice::query()->findOrFail($draft['id']);

    expect($invoice->origin)->toBe('commitment')->and($invoice->commitment_id)->toBe($commitment)
        ->and($invoice->buyer_reference)->toBe('BC-2027-04')->and($invoice->service_code)->toBe('FORMATION')
        ->and($invoice->commitment_label)->toBe('Marché n° 2026-12 – lot 1 – janvier 2027')
        ->and($invoice->total_ht_cents)->toBe(69375)
        ->and($draft['url'])->toBe('/finance/invoices/'.$invoice->id);
    $line = InvoiceLine::query()->where('invoice_id', $invoice->id)->sole();
    expect($line->match_key)->toBe('lot:1:session:a:hours')->and($line->match_quantity)->toBe(2250);
});

it('refuses a second open draft with the same key', function () {
    [, $commitment] = ciDraft();

    expect(fn () => ciDraft($commitment))->toThrow(ValidationException::class);
    expect(ciDraft($commitment, 'period:2027-02:2027-02:lot:1')[0]['id'])->toBeString();
});

it('refuses a commitment draft without the scope « Tout »', function () {
    expect(fn () => app(CommitmentInvoices::class)->draft(frAccountant(AccessScope::Das), [], []))
        ->toThrow(fn (UserFacingHttpException $e) => expect($e->getStatusCode())->toBe(403));
});

it('counts what validated pieces settle, credit notes deducted, never a draft', function () {
    [$draft, $commitment] = ciDraft();
    expect(CommitmentInvoices::settled([$commitment]))->toBe([]);

    $user = frAccountant();
    $invoice = app(InvoiceValidator::class)->validate(Invoice::query()->findOrFail($draft['id']), $user);
    expect(CommitmentInvoices::settled([$commitment]))->toBe([$commitment => ['lot:1:session:a:hours' => 2250]])
        ->and(CommitmentInvoices::coversFunding($commitment, ['lot:1:session:a:hours']))->toBeTrue();

    app(InvoiceValidator::class)->validate(app(CreditNotes::class)->create($user, $invoice), $user);
    expect(CommitmentInvoices::settled([$commitment]))->toBe([$commitment => ['lot:1:session:a:hours' => 0]])
        ->and(CommitmentInvoices::coversFunding($commitment, ['lot:1:session:a:hours']))->toBeFalse();

    $documents = CommitmentInvoices::documents([$commitment])[$commitment];
    expect(array_column($documents, 'kind'))->toBe([Invoice::INVOICE, Invoice::CREDIT_NOTE])
        ->and($documents[0]['remaining_cents'])->toBe(0);
});

it('makes a credit-note draft of an amount, within what is left of the invoice', function () {
    [$draft] = ciDraft();
    $user = frAccountant();
    $invoice = app(InvoiceValidator::class)->validate(Invoice::query()->findOrFail($draft['id']), $user);

    $credit = Invoice::query()->findOrFail(app(CommitmentInvoices::class)->creditDraft($user, $invoice->id, 10000, 'Solde du marché')['id']);
    expect($credit->kind)->toBe(Invoice::CREDIT_NOTE)->and($credit->total_ht_cents)->toBe(-10000)
        ->and($credit->corrected_invoice_id)->toBe($invoice->id)->and($credit->commitment_id)->toBe($invoice->commitment_id);
    expect(fn () => app(CommitmentInvoices::class)->creditDraft($user, $invoice->id, 99999, 'Trop'))->toThrow(ValidationException::class);
});

it('runs the registered check at validation: refused, no number used', function () {
    [$draft] = ciDraft();
    CommitmentDueCheck::register('test', fn (array $draft) => throw new UserFacingHttpException(409, 'Ces quantités viennent d\'être facturées.'));

    expect(fn () => app(InvoiceValidator::class)->validate(Invoice::query()->findOrFail($draft['id']), frAccountant()))
        ->toThrow(fn (UserFacingHttpException $e) => expect($e->getStatusCode())->toBe(409));
    expect(Invoice::query()->whereNotNull('number')->count())->toBe(0);
});

it('puts the market reference on a dossier invoice of a funding attached to a commitment', function () {
    $x = fiSeed();
    CommitmentReferences::register('test', fn (string $fundingId) => $fundingId === $x['funding']->id
        ? ['buyer_reference' => 'BC-2027-04', 'label' => 'Marché n° 2026-12 – lot 1'] : null);

    $draft = fiDrafts()->manual(fiManager(), $x['dossier']->id, 'funding:'.$x['funding']->id);
    expect($draft->buyer_reference)->toBe('BC-2027-04')->and($draft->commitment_label)->toBe('Marché n° 2026-12 – lot 1');
});
