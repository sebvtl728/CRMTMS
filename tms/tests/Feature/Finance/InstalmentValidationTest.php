<?php

use App\Exceptions\UserFacingHttpException;
use App\Modules\Core\Documents\PdfRenderingFailed;
use App\Modules\Core\Tenancy\TenantStorage;
use App\Modules\Core\Users\User;
use App\Modules\Finance\Invoices\Invoice;
use App\Modules\Finance\Invoices\InvoiceDrafts;
use App\Modules\Finance\Invoices\InvoiceStatus;
use App\Modules\Finance\Invoices\InvoiceValidator;
use App\Modules\Finance\Permissions;
use App\Modules\Finance\Public\InstalmentDueCheck;
use App\Modules\Finance\Public\InstalmentInvoices;
use App\Modules\Finance\Public\InvoicedElsewhere;
use App\Modules\Finance\Public\ValidatedInvoices;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

require_once __DIR__.'/../Sessions/Support/lot2a.php';
require_once __DIR__.'/../Sessions/Support/planning.php';
require_once __DIR__.'/Support/invoices.php';
require_once __DIR__.'/Support/payments.php';

beforeEach(function () {
    plSetUp();
    fakeImportDisk();
    payGotenberg();
    $this->travelTo(CarbonImmutable::parse('2026-11-17 10:00', 'Europe/Paris'));
    InstalmentDueCheck::flush();
    ValidatedInvoices::flush();
});

afterEach(function () {
    InstalmentDueCheck::flush();
    ValidatedInvoices::flush();
    InvoicedElsewhere::flush();
});

/** An OPCO funding billed elsewhere (by instalments) and an instalment draft of 2 500 € on it. */
function ivDraft(string $key = 'opco:x:1'): array
{
    $x = fiSeed();
    $f = $x['funding']->id;
    InvoicedElsewhere::register('test', fn (array $ids) => in_array($f, $ids, true) ? [$f => 'Facturé par échéances OPCO'] : []);
    $r = app(InstalmentInvoices::class)->draft(null,
        ['dossier_id' => $x['dossier']->id, 'funding_id' => $f, 'draft_key' => $key, 'period_from' => '2026-09-01', 'period_to' => '2026-12-31'],
        [['label' => 'Pédagogie', 'description' => 'Échéance 1', 'unit_price_cents' => 250000, 'match_key' => 'opco:PEDAGOGIE']]);

    return [Invoice::query()->findOrFail($r['id']), $x];
}

function ivAccountant(): User
{
    return fiManager([Permissions::VALIDATE => null]);
}

it('validates an instalment invoice to a funding billed elsewhere', function () {
    [$draft] = ivDraft();

    $invoice = app(InvoiceValidator::class)->validate($draft, ivAccountant());

    expect($invoice->status)->toBe(InvoiceStatus::Validated)->and($invoice->number)->not->toBeNull()
        ->and($invoice->draft_key)->toBe('opco:x:1');
});

it('lets the module refuse the validation of an instalment invoice', function () {
    [$draft] = ivDraft();
    $seen = null;
    InstalmentDueCheck::register('test', function (array $values) use (&$seen) {
        $seen = $values;
        throw new UserFacingHttpException(409, 'Échéance déjà facturée.');
    });

    expect(fn () => app(InvoiceValidator::class)->validate($draft, ivAccountant()))->toThrow(UserFacingHttpException::class, 'Échéance déjà facturée.')
        ->and(Invoice::query()->find($draft->id)->number)->toBeNull()
        ->and($seen)->toMatchArray(['id' => $draft->id, 'draft_key' => 'opco:x:1', 'total_ttc_cents' => 250000])
        ->and($seen['lines'])->toBe([['match_key' => 'opco:PEDAGOGIE', 'total_ht_cents' => 250000]]);
});

it('tells the modules once the validation is committed, never on a rollback', function () {
    $told = [];
    ValidatedInvoices::register('test', function (array $piece) use (&$told) {
        $told[] = $piece;
    });
    [$draft] = ivDraft();
    app(InvoiceValidator::class)->validate($draft, ivAccountant());

    expect($told)->toHaveCount(1)->and($told[0])->toMatchArray(['id' => $draft->id, 'kind' => 'invoice', 'draft_key' => 'opco:x:1', 'funding_id' => $draft->funding_id]);

    [$second] = ivDraft('opco:x:2');
    Http::swap(new Factory);
    Http::fake(['gotenberg:3000/*' => Http::response('down', 500)]);
    expect(fn () => app(InvoiceValidator::class)->validate($second, ivAccountant()))->toThrow(PdfRenderingFailed::class)
        ->and($told)->toHaveCount(1);
});

it('keeps the validation when a listener fails', function () {
    ValidatedInvoices::register('test', fn () => throw new RuntimeException('module en panne'));
    [$draft] = ivDraft();

    expect(app(InvoiceValidator::class)->validate($draft, ivAccountant())->status)->toBe(InvoiceStatus::Validated);
});

it('serves the frozen invoice and its verified archive only', function () {
    [$draft] = ivDraft();
    expect(InstalmentInvoices::frozen($draft->id))->toBeNull()->and(app(InstalmentInvoices::class)->archive($draft->id))->toBeNull();

    $invoice = app(InvoiceValidator::class)->validate($draft, ivAccountant());
    $frozen = InstalmentInvoices::frozen($invoice->id);
    $archive = app(InstalmentInvoices::class)->archive($invoice->id);

    expect($frozen)->toMatchArray(['id' => $invoice->id, 'number' => $invoice->number, 'issued_on' => '2026-11-17', 'total_ttc_cents' => 250000,
        'draft_key' => 'opco:x:1', 'funding_id' => $invoice->funding_id])
        ->and($frozen['lines'])->toBe([['label' => 'Pédagogie', 'total_ht_cents' => 250000, 'match_key' => 'opco:PEDAGOGIE']])
        ->and($archive['bytes'])->toStartWith('%PDF')->and($archive['file_name'])->toEndWith('.pdf');

    Storage::disk(TenantStorage::DISK)->put($invoice->pdf_path, 'altéré');
    expect(app(InstalmentInvoices::class)->archive($invoice->id))->toBeNull();
});

it('still refuses an ordinary invoice to a funding billed elsewhere', function () {
    [, $x] = ivDraft();
    $ordinary = app(InvoiceDrafts::class)->manual(fiManager(), $x['dossier']->id, 'contractor');
    $ordinary->forceFill(['recipient_type' => 'organisation', 'recipient_id' => $x['funding']->funder_organisation_id, 'funding_id' => $x['funding']->id])->save();

    expect(fn () => app(InvoiceValidator::class)->validate($ordinary->refresh(), ivAccountant()))
        ->toThrow(UserFacingHttpException::class, 'Ce destinataire ne peut plus être facturé');
});
