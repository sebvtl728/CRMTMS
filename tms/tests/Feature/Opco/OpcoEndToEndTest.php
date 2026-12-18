<?php

use App\Modules\Connectors\Core\HostPolicy;
use App\Modules\Finance\Invoices\Invoice;
use App\Modules\Finance\Invoices\InvoiceStatus;
use App\Modules\Finance\Invoices\InvoiceValidator;
use App\Modules\Finance\Payments\Balances;
use App\Modules\Finance\Payments\Payment;
use App\Modules\Finance\Permissions as FinancePermissions;
use App\Modules\Opco\Models\OpcoDossier;
use App\Modules\Opco\Models\OpcoInstalment;
use App\Modules\Opco\Models\OpcoInvoiceTransmission;
use App\Modules\Sessions\Fundings\FundingStatus;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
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
});
afterEach(fn () => HostPolicy::resolveUsing(null));

/**
 * The fake OPCO of the specification's examples (no real data): the dossier
 * with its two instalments, the invoice accepted as FAC-1, and the invoice
 * states the test sets in $states.
 *
 * @param  array<string, mixed>  $dossier
 */
function e2eFake(array $dossier, ArrayObject $states): void
{
    $etat = ['numeroInterne' => $dossier['cerfa']['numeroInterne'], 'numeroExterne' => $dossier['cerfa']['numeroExterne'],
        'numeroDeca' => $dossier['cerfa']['numeroDeca'], 'etat' => $dossier['cerfa']['etat']];
    Http::swap((new Factory)->preventStrayRequests());
    payGotenberg();
    opFakeApi([$dossier], [
        OPCO_API.'/v2/dossiers/etats?*' => Http::response(['total' => 1, 'count' => 1, 'page' => 1, 'EtatDossierResult' => [$etat]]),
        OPCO_API.'/v2/cfakeyinfo?*' => Http::response(['dateFinValidite' => '2028-01-02T00:00:00+01:00']),
        OPCO_API.'/v1/factures' => Http::response(['numeroInterneFacture' => 'FAC-1'], 201),
        OPCO_API.'/v2/factures/etats?*' => fn (Request $r) => Http::response(['total' => count($states), 'count' => count($states), 'page' => 1, 'factures' => $states->getArrayCopy()]),
    ]);
}

it('follows a contract from the OPCO dossier to the recorded transfer', function () {
    $x = opContract();
    opConfig(['payment_method_id' => payMethod()]);
    $api = opApiDossier();
    $base = $api['echeances'][0];
    $api['echeances'] = [
        [...$base, 'numero' => 1, 'dateOuverture' => '2027-01-05T00:00:00+01:00', 'dateDebut' => '2027-01-04', 'dateFin' => '2027-06-30',
            'montantTotal' => 2500, 'dontMajorationRqth' => 0, 'dontMontantPedagogie' => 2500, 'montantRegle' => 0, 'montantEnCoursInstruction' => 0,
            'siretCfa' => '98765432400019', 'codification' => 'E1'],
        [...$base, 'numero' => 2, 'dateOuverture' => '2027-07-01T00:00:00+02:00', 'dateDebut' => '2027-07-01', 'dateFin' => '2027-12-31',
            'montantTotal' => 4000, 'dontMajorationRqth' => 0, 'dontMontantPedagogie' => 4000, 'montantRegle' => 0, 'montantEnCoursInstruction' => 0,
            'siretCfa' => '98765432400019', 'codification' => 'E2'],
    ];
    $states = new ArrayObject([]);
    e2eFake($api, $states);

    // 1. The hourly sync links the contract deposited by the employer and drafts the opened instalment.
    $this->artisan('tms:opco:sync')->assertSuccessful();

    $d = OpcoDossier::query()->sole();
    $draft = Invoice::query()->where('draft_key', OpcoInstalment::draftKey($d->id, 1))->sole();
    expect($d->funding_id)->toBe($x['funding']->id)
        ->and($x['funding']->fresh()->status)->toBe(FundingStatus::Agreed)
        ->and($draft->status)->toBe(InvoiceStatus::Draft)
        ->and(Invoice::query()->where('draft_key', OpcoInstalment::draftKey($d->id, 2))->exists())->toBeFalse();

    // 2. The accountant validates it: the invoice leaves for the OPCO with its PDF.
    $invoice = app(InvoiceValidator::class)->validate($draft, fiManager([FinancePermissions::VALIDATE => null]));

    $t = OpcoInvoiceTransmission::query()->sole();
    expect($t->invoice_id)->toBe($invoice->id)->and($t->status)->toBe(OpcoInvoiceTransmission::SENT)
        ->and($t->numero_interne_facture)->toBe('FAC-1');
    Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/v1/factures') && $r->isMultipart());

    // 3. The OPCO pays it: the next sync records the transfer and settles the invoice.
    $states->append(['numeroInterneFacture' => 'FAC-1', 'referenceFactureCFA' => $invoice->number, 'montantFacture' => 2500,
        'etatFacture' => 'REGLE', 'referenceVirement' => 'VIR-2027000001', 'dateReglement' => '2027-01-09T00:00:00+01:00']);
    $this->travelTo(CarbonImmutable::parse('2027-01-11 10:00', 'Europe/Paris'));
    $this->artisan('tms:opco:sync')->assertSuccessful();

    $payment = Payment::query()->sole();
    expect($payment->amount_cents)->toBe(250000)->and($payment->reference)->toBe('VIR-2027000001')
        ->and(Balances::of([$invoice->id])[$invoice->id]['remaining_cents'])->toBe(0)
        ->and($t->fresh()->etat)->toBe('REGLE')->and($t->fresh()->paid_cents)->toBe(250000)
        ->and(Payment::query()->count())->toBe(1);
});
