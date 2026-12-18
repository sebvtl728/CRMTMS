<?php

use App\Modules\Connectors\Core\HostPolicy;
use App\Modules\Core\Tenancy\TenantStorage;
use App\Modules\Finance\Invoices\Invoice;
use App\Modules\Finance\Invoices\InvoiceValidator;
use App\Modules\Finance\Permissions as FinancePermissions;
use App\Modules\Opco\Billing\OpcoInstalmentBilling;
use App\Modules\Opco\Models\OpcoInvoiceTransmission;
use App\Modules\Opco\Todo\OpcoWorklist;
use App\Modules\Opco\Transmission\OpcoTransmissions;
use App\Modules\Opco\Transmission\TransmitOpcoInvoice;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

require_once __DIR__.'/Support/opco.php';
require_once __DIR__.'/../Finance/Support/invoices.php';
require_once __DIR__.'/../Finance/Support/payments.php';

beforeEach(function () {
    opSetUp();
    fakeImportDisk();
    Mail::fake();
    $this->travelTo(CarbonImmutable::parse('2027-01-10 10:00', 'Europe/Paris'));
    opIssuer();
});
afterEach(fn () => HostPolicy::resolveUsing(null));

/** The OPCO answering POST /v1/factures with $status (201: its number FAC-202107150102), and Gotenberg. */
function trFake(int $status = 201): void
{
    payGotenberg();
    opFakeApi([], [OPCO_API.'/v1/factures' => $status === 201
        ? Http::response(['numeroInterneFacture' => 'FAC-202107150102'], 201)
        : Http::response(['errors' => [['code' => 'E12', 'description' => 'Numéro de dossier inconnu']]], $status)]);
}

/** An instalment draft of 2 500 € validated (its transmission queued, run at once by the sync queue). */
function trValidated(): Invoice
{
    $i = ibLinked();
    $r = app(OpcoInstalmentBilling::class)->draft(fiManager(), $i);

    return app(InvoiceValidator::class)->validate(Invoice::query()->findOrFail($r['id']), fiManager([FinancePermissions::VALIDATE => null]));
}

it('transmits a validated instalment invoice once, with its archived PDF', function () {
    trFake();
    $invoice = trValidated();

    Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/v1/factures')
        && str_contains($r->body(), '"siretEmetteur":"98765432400019"')
        && str_contains($r->body(), '"ibanEmetteur":"FR7630006000011234567890189"')
        && str_contains($r->body(), '"montantTotal":2500.00')
        && str_contains($r->body(), '"natureLigne":"PEDAGOGIE"')
        && str_contains($r->body(), '"numeroDossier":"2027-APP-1"')
        && str_contains($r->body(), '"dateEmission":"2027-01-10T00:00:00+01:00"')
        && str_contains($r->body(), '"numero":"'.$invoice->number.'"')
        && str_contains($r->body(), '%PDF-1.7 facture'));
    $t = OpcoInvoiceTransmission::query()->sole();
    expect($t->status)->toBe('sent')->and($t->numero_interne_facture)->toBe('FAC-202107150102')->and($t->etat)->toBe('TRANSMIS')
        ->and($t->connector_run_id)->not->toBeNull();
});

it('never transmits the same invoice twice', function () {
    trFake();
    $invoice = trValidated();
    OpcoTransmissions::onValidated(['id' => $invoice->id, 'kind' => 'invoice', 'dossier_id' => $invoice->dossier_id, 'funding_id' => $invoice->funding_id,
        'draft_key' => $invoice->draft_key, 'corrected_invoice_id' => null]);

    expect(OpcoInvoiceTransmission::query()->count())->toBe(1);
    expect(collect(Http::recorded())->filter(fn ($p) => str_ends_with($p[0]->url(), '/v1/factures'))->count())->toBe(1);
});

it('sends nothing when the archive no longer matches its fingerprint', function () {
    trFake(400);
    $invoice = trValidated();
    $t = OpcoInvoiceTransmission::query()->sole();
    $t->update(['status' => 'failed']);
    foreach (Storage::disk(TenantStorage::DISK)->allFiles() as $file) {
        if (str_ends_with($file, '.pdf')) {
            Storage::disk(TenantStorage::DISK)->put($file, '%PDF-1.7 altéré');
        }
    }

    app(OpcoTransmissions::class)->retry(fiManager(), $t->fresh());

    expect($t->fresh()->status)->toBe('failed')
        ->and($t->fresh()->error)->toBe('Le PDF archivé de la facture est introuvable ou altéré : rien n\'a été transmis.');
    expect(collect(Http::recorded())->filter(fn ($p) => str_ends_with($p[0]->url(), '/v1/factures'))->count())->toBe(1);
});

it('offers a retry after a refusal and sends nothing by e-mail', function () {
    trFake(400);
    trValidated();
    $t = OpcoInvoiceTransmission::query()->sole();
    expect($t->status)->toBe('failed')->and($t->error)->toContain('Numéro de dossier inconnu');

    $user = fiManager();
    $this->actingAs($user)->post("/opco/transmissions/{$t->id}/retry")->assertRedirect();
    expect($t->fresh()->status)->toBe('failed');

    Http::swap((new Factory)->preventStrayRequests());
    trFake();
    $this->post("/opco/transmissions/{$t->id}/retry")->assertRedirect();
    expect($t->fresh()->status)->toBe('sent');
    $this->post("/opco/transmissions/{$t->id}/retry")->assertStatus(409);
    Mail::assertNothingSent();
    Mail::assertNothingQueued();
});

it('alerts on a credit note of a transmitted invoice without sending it', function () {
    trFake();
    $invoice = trValidated();

    OpcoTransmissions::onValidated(['id' => (string) Str::uuid7(), 'kind' => 'credit_note', 'dossier_id' => $invoice->dossier_id,
        'funding_id' => $invoice->funding_id, 'draft_key' => null, 'corrected_invoice_id' => $invoice->id]);

    expect(OpcoInvoiceTransmission::query()->count())->toBe(1)
        ->and(OpcoInvoiceTransmission::query()->sole()->opco_comment)->toBe('Avoir émis sur cette facture : régularisez sur le portail de l\'OPCO.');
});

it('ignores an ordinary invoice', function () {
    OpcoTransmissions::onValidated(['id' => (string) Str::uuid7(), 'kind' => 'invoice', 'dossier_id' => null, 'funding_id' => null,
        'draft_key' => null, 'corrected_invoice_id' => null]);
    OpcoTransmissions::onValidated(['id' => (string) Str::uuid7(), 'kind' => 'invoice', 'dossier_id' => null, 'funding_id' => null,
        'draft_key' => 'marches:x', 'corrected_invoice_id' => null]);

    expect(OpcoInvoiceTransmission::query()->count())->toBe(0);
});

it('never posts again by itself an invoice the OPCO may have received (no answer)', function () {
    payGotenberg();
    opFakeApi([], [OPCO_API.'/v1/factures' => fn () => throw new ConnectionException('cURL error 28: Operation timed out')]);
    trValidated();

    $t = OpcoInvoiceTransmission::query()->sole();
    expect($t->status)->toBe('failed')->and($t->error)->toBe(TransmitOpcoInvoice::UNCERTAIN);
    Http::assertSentCount(2); // the token, then one POST only
});

it('turns a transmission whose job gave up into a failure to retry', function () {
    trFake(400);
    trValidated();
    $t = OpcoInvoiceTransmission::query()->sole();
    $t->update(['status' => 'pending', 'error' => null]);

    (new TransmitOpcoInvoice($t->id))->failed(new RuntimeException('boom'));

    expect($t->fresh()->status)->toBe('failed')->and($t->fresh()->error)->toBe('Transmission à l\'OPCO impossible.');
});

it('lets the user retry a transmission stuck in progress, and counts it to handle', function () {
    trFake(400);
    trValidated();
    $t = OpcoInvoiceTransmission::query()->sole();
    $t->forceFill(['status' => 'pending', 'error' => null, 'updated_at' => now()->subMinutes(30)])->saveQuietly();
    $user = fiManager();

    $this->actingAs($user)->post("/opco/transmissions/{$t->id}/retry")->assertStatus(409);
    expect(OpcoWorklist::invoiceIssues($user))->toBe(0);

    $t->forceFill(['updated_at' => now()->subHours(3)])->saveQuietly();
    expect(OpcoWorklist::invoiceIssues($user))->toBe(1);
    Http::swap((new Factory)->preventStrayRequests());
    trFake();
    $this->post("/opco/transmissions/{$t->id}/retry")->assertRedirect();
    expect($t->fresh()->status)->toBe('sent');
});
