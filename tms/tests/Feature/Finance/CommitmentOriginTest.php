<?php

use App\Modules\Core\Access\AccessScope;
use App\Modules\Finance\Integrity;
use App\Modules\Finance\Invoices\Invoice;
use App\Modules\Finance\Invoices\InvoiceLine;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

require_once __DIR__.'/Support/free.php';
require_once __DIR__.'/Support/invoices.php';

beforeEach(function () {
    plSetUp();
    fakeImportDisk();
    frGotenberg();
    $this->travelTo(CarbonImmutable::parse('2026-11-20 10:00', 'Europe/Paris'));
});

/** A free draft turned into a commitment-origin draft (Marches M4). */
function coDraft(?object $region = null): Invoice
{
    $invoice = frDraft($region ?? frRegion(), [['Lot 1 – S-2026-0001', 120000, null]]);
    DB::table('invoices')->where('id', $invoice->id)->update([
        'origin' => Invoice::ORIGIN_COMMITMENT, 'commitment_id' => (string) Str::uuid7(), 'commitment_label' => 'Marché n° 2026-12 – lot 1',
    ]);
    DB::table('invoice_lines')->where('invoice_id', $invoice->id)->update(['match_key' => 'lot:a:session:b:hours', 'match_quantity' => 2250]);

    return $invoice->fresh();
}

it('stores a commitment-origin invoice without dossier', function () {
    $invoice = coDraft();

    expect($invoice->isWithoutDossier())->toBeTrue()->and($invoice->isFree())->toBeFalse()
        ->and($invoice->commitment_label)->toBe('Marché n° 2026-12 – lot 1');
    expect(InvoiceLine::query()->where('invoice_id', $invoice->id)->value('match_quantity'))->toBe(2250);

    $dossier = l2Dossier();
    expect(fn () => DB::table('invoices')->where('id', $invoice->id)->update(['dossier_id' => $dossier->id]))->toThrow(QueryException::class);
});

it('keeps the hash of older invoices unchanged and hashes the commitment fields', function () {
    $region = frRegion();
    $free = frDraft($region, [['Composante', 1000, null]]);
    expect(Integrity::canonical($free))->not->toContain('commitment_id')->not->toContain('match_key')->not->toContain('commitment_label');

    $invoice = coDraft($region);
    expect(Integrity::canonical($invoice))->toContain('"origin":"commitment"')->toContain('"commitment_id":"'.$invoice->commitment_id.'"')
        ->toContain('"match_key":"lot:a:session:b:hours"')->toContain('"match_quantity":2250');
});

it('lets only an all-scope reader see a commitment invoice', function () {
    $invoice = coDraft();

    $this->actingAs(frAccountant())->get('/finance/invoices/'.$invoice->id)->assertOk()
        ->assertInertia(fn ($page) => $page->where('invoice.origin', 'commitment')->where('invoice.dossier', null));
    $this->actingAs(frAccountant(AccessScope::Das))->get('/finance/invoices/'.$invoice->id)->assertNotFound();
});
