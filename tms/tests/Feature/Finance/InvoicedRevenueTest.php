<?php

use App\Modules\Core\Access\AccessScope;
use App\Modules\Core\Companies\Company;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Core\Tenancy\Tenant;
use App\Modules\Core\Tenancy\TenantContext;
use App\Modules\Core\Users\User;
use App\Modules\Crm\Dashboard\DashboardFilters;
use App\Modules\Crm\Dashboard\Indicators;
use App\Modules\Crm\Organisations\Organisation;
use App\Modules\Crm\Permissions as CrmPermissions;
use App\Modules\Finance\Invoices\Invoice;
use App\Modules\Finance\Invoices\InvoiceLine;
use App\Modules\Finance\Invoices\InvoiceStatus;
use App\Modules\Finance\Permissions;
use App\Modules\Finance\Public\InvoicedRevenue;
use App\Modules\Sessions\Dossiers\Dossier;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Symfony\Component\HttpKernel\Exception\HttpException;

require_once __DIR__.'/../Sessions/Support/lot2a.php';
require_once __DIR__.'/../Sessions/Support/planning.php';

beforeEach(function () {
    plSetUp();
    $this->travelTo(CarbonImmutable::parse('2026-12-10 10:00', 'Europe/Paris'));
});

/**
 * An invoice (or credit note) written straight in the tables, then issued on
 * $issuedOn with $status (draft: left as it is). $lines: [cents, dossier line id|null].
 *
 * @param  list<array{0: int, 1?: string|null}>  $lines
 * @param  array<string, mixed>  $over
 */
function irInvoice(?Dossier $dossier, array $lines, ?string $issuedOn, InvoiceStatus $status = InvoiceStatus::Validated, array $over = []): Invoice
{
    static $n = 0;
    $n++;
    $company = $dossier?->company_id ?? (Company::query()->where('is_default', true)->first() ?? Company::factory()->default()->create())->id;
    $recipient = $dossier?->account_organisation_id ?? Organisation::query()->create(['name' => 'Région'])->id;
    $invoice = Invoice::query()->create([
        'company_id' => $company, 'kind' => Invoice::INVOICE, 'origin' => $dossier === null ? Invoice::ORIGIN_FREE : Invoice::ORIGIN_DOSSIER,
        'dossier_id' => $dossier?->id, 'recipient_type' => 'organisation', 'recipient_id' => $recipient,
        'rhythm' => 'free', 'basis' => 'free', ...$over,
    ]);
    $total = 0;
    foreach ($lines as $i => $line) {
        InvoiceLine::query()->create([
            'invoice_id' => $invoice->id, 'position' => $i, 'kind' => InvoiceLine::FREE, 'label' => 'Ligne '.$i, 'quantity' => '1',
            'unit' => 'forfait', 'unit_price_cents' => $line[0], 'vat_rate' => '20.00', 'total_ht_cents' => $line[0], 'dossier_line_id' => $line[1] ?? null,
        ]);
        $total += $line[0];
    }
    $invoice->forceFill(['total_ht_cents' => $total, 'total_vat_cents' => intdiv($total, 5), 'total_ttc_cents' => $total + intdiv($total, 5)])->save();
    if ($status !== InvoiceStatus::Draft) {
        $invoice->forceFill([
            'status' => $status, 'issued_on' => $issuedOn, 'validated_at' => CarbonImmutable::now(),
            'number' => ($invoice->kind === Invoice::CREDIT_NOTE ? 'AV' : 'F').'-2026-'.str_pad((string) $n, 5, '0', STR_PAD_LEFT),
        ])->save();
    }

    return $invoice->refresh();
}

/** A credit note of $invoice for $cents (negative lines), issued on $issuedOn. */
function irCredit(Invoice $invoice, int $cents, string $issuedOn): Invoice
{
    $dossier = $invoice->dossier_id === null ? null : Dossier::withTrashed()->findOrFail($invoice->dossier_id);

    return irInvoice($dossier, [[-$cents]], $issuedOn, over: [
        'kind' => Invoice::CREDIT_NOTE, 'corrected_invoice_id' => $invoice->id, 'recipient_id' => $invoice->recipient_id, 'company_id' => $invoice->company_id,
    ]);
}

function irDas(string $label): string
{
    return crmItem(ReferenceList::Das, $label)->id;
}

/** Who reads the invoices on $scope (null: « Tout l'organisme »). */
function irViewer(?AccessScope $scope = null): User
{
    return l2User([Permissions::VIEW => $scope]);
}

it('sums the issued invoices minus their credit notes, HT in cents, by month and by DAS', function () {
    $hotel = l2Dossier();
    $digital = l2Dossier(training: l2Training('Excel avancé', 'Métiers supports'));

    $first = irInvoice($hotel, [[100000], [5050]], '2026-11-03');
    irInvoice($digital, [[42000]], '2026-11-20', InvoiceStatus::Sent);
    irInvoice($hotel, [[99999]], null, InvoiceStatus::Draft); // a draft never counts
    irCredit($first, 30000, '2026-12-02');

    $result = InvoicedRevenue::between(irViewer(), '2026-11-01', '2026-12-31');

    expect($result['total_cents'])->toBe(100000 + 5050 + 42000 - 30000)
        ->and($result['by_month'])->toBe(['2026-11' => 147050, '2026-12' => -30000])
        ->and($result['by_das'])->toEqualCanonicalizing([irDas('Hôtellerie-restauration') => 75050, irDas('Métiers supports') => 42000]);
});

it('takes the DAS of the dossier line, else of the dossier, and keeps the invoices without dossier apart', function () {
    $dossier = l2Dossier();
    $line = $dossier->lines()->firstOrFail();
    $line->forceFill(['das_id' => irDas('Métiers supports')])->save();

    irInvoice($dossier, [[20000, $line->id], [3000]], '2026-11-10');
    irInvoice(null, [[7000]], '2026-11-12'); // free invoice: no DAS

    $result = InvoicedRevenue::between(irViewer(), '2026-11-01', '2026-11-30');

    expect($result['by_das'])->toEqualCanonicalizing([
        irDas('Métiers supports') => 20000, irDas('Hôtellerie-restauration') => 3000, InvoicedRevenue::NO_DAS => 7000,
    ])->and($result['total_cents'])->toBe(30000);
});

it('reads the period in Paris days, both bounds included', function () {
    $dossier = l2Dossier();
    irInvoice($dossier, [[100]], '2026-10-31');
    irInvoice($dossier, [[200]], '2026-11-01');
    irInvoice($dossier, [[400]], '2026-11-30');
    irInvoice($dossier, [[800]], '2026-12-01');

    // Late in the evening of 30 November in Paris (already 1 December in some zones, not in Paris).
    $this->travelTo(CarbonImmutable::parse('2026-11-30 23:30', 'Europe/Paris'));

    expect(InvoicedRevenue::between(irViewer(), '2026-11-01', '2026-11-30')['total_cents'])->toBe(600)
        ->and(InvoicedRevenue::between(irViewer(), '2026-11-30', '2026-12-01')['by_month'])->toBe(['2026-11' => 400, '2026-12' => 800]);
});

it('follows the scope of finance.invoices.view, free invoices on « Tout » only', function () {
    $mine = irViewer(AccessScope::Own);
    irInvoice(l2Dossier(overrides: ['responsible_user_id' => $mine->id]), [[1000]], '2026-11-05');
    irInvoice(l2Dossier(), [[2000]], '2026-11-05');
    irInvoice(null, [[4000]], '2026-11-05');

    expect(InvoicedRevenue::between($mine, '2026-11-01', '2026-11-30')['total_cents'])->toBe(1000)
        ->and(InvoicedRevenue::between(irViewer(), '2026-11-01', '2026-11-30')['total_cents'])->toBe(7000)
        ->and(fn () => InvoicedRevenue::between(l2User([CrmPermissions::REVENUE_VIEW => null]), '2026-11-01', '2026-11-30'))
        ->toThrow(HttpException::class);
});

it('narrows to one DAS and to the dossiers of one responsible', function () {
    $owner = irViewer();
    irInvoice(l2Dossier(overrides: ['responsible_user_id' => $owner->id]), [[1000]], '2026-11-05');
    irInvoice(l2Dossier(training: l2Training('Excel avancé', 'Métiers supports')), [[2000]], '2026-11-05');
    irInvoice(null, [[4000]], '2026-11-05');

    expect(InvoicedRevenue::between(irViewer(), '2026-11-01', '2026-11-30', ['das' => irDas('Métiers supports')])['total_cents'])->toBe(2000)
        ->and(InvoicedRevenue::between(irViewer(), '2026-11-01', '2026-11-30', ['responsible' => $owner->id])['total_cents'])->toBe(1000);
});

it('never counts the invoices of another organisme', function () {
    irInvoice(l2Dossier(), [[1000]], '2026-11-05');
    $current = tenant();
    $other = Tenant::factory()->create();
    app(TenantContext::class)->run($other, function () {
        Company::factory()->default()->create();
        irInvoice(null, [[50000]], '2026-11-05');
    });
    inTenant($current);

    expect(InvoicedRevenue::between(irViewer(), '2026-11-01', '2026-11-30')['total_cents'])->toBe(1000);
});

it('reads the revenue in a number of queries independent of the invoices', function () {
    $count = function (): int {
        $viewer = irViewer();
        InvoicedRevenue::between($viewer, '2026-11-01', '2026-11-30');
        Cache::flush();
        DB::flushQueryLog();
        DB::enableQueryLog();
        InvoicedRevenue::between($viewer, '2026-11-01', '2026-11-30');
        $n = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $n;
    };
    $first = l2Dossier();
    irInvoice($first, [[1000, $first->lines()->firstOrFail()->id]], '2026-11-05');
    $few = $count();

    foreach (['Compétences transversales', 'Hôtellerie-restauration', 'Métiers supports', 'Mobilités professionnelles'] as $i => $das) {
        $dossier = l2Dossier(training: l2Training('Formation '.$i, $das));
        $line = $dossier->lines()->firstOrFail();
        irInvoice($dossier, [[1000, $line->id], [500]], '2026-11-0'.($i + 1));
        irInvoice(null, [[300]], '2026-11-0'.($i + 1));
    }

    expect($count())->toBe($few);
});

it('is a « CA facturé » card of the month dashboards, linking to the invoices of the period', function () {
    irInvoice(l2Dossier(), [[100000]], '2026-11-05');
    irInvoice(l2Dossier(training: l2Training('Excel avancé', 'Métiers supports')), [[50000]], '2026-11-06');
    irInvoice(l2Dossier(), [[7000]], '2026-10-06');

    $indicator = Indicators::get(InvoicedRevenue::INDICATOR);
    $filters = DashboardFilters::from(['preset' => 'last_month'], CarbonImmutable::now(), 'month');
    $value = $indicator->value($filters, irViewer())->toArray();

    expect($indicator->tab())->toBe('month')
        ->and($indicator->permission())->toBe(Permissions::VIEW)
        ->and($indicator->label())->toBe('CA facturé')
        ->and($value['value'])->toBe(150000)
        ->and($value['unit'])->toBe('cents')
        ->and($value['breakdown'])->toBe([['label' => 'Métiers supports', 'value' => 50000], ['label' => 'Hôtellerie-restauration', 'value' => 100000]]) // order of the DAS list
        ->and($indicator->detailUrl($filters))->toBe(route('finance.invoices.index', ['from' => '2026-11-01', 'to' => '2026-11-30']));
});

it('filters the list of invoices on the issue day', function () {
    $dossier = l2Dossier();
    $in = irInvoice($dossier, [[100]], '2026-11-30');
    irInvoice($dossier, [[200]], '2026-12-01');
    irInvoice($dossier, [[300]], null, InvoiceStatus::Draft);

    $this->actingAs(l2User([Permissions::VIEW => null, 'sessions.dossiers.view' => null]))
        ->get(route('finance.invoices.index', ['from' => '2026-11-01', 'to' => '2026-11-30']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters.from', '2026-11-01')->where('filters.to', '2026-11-30')
            ->has('invoices.data', 1)->where('invoices.data.0.id', $in->id));
});

it('adds an « invoiced » column by DAS on the revenue page for who reads the invoices', function () {
    irInvoice(l2Dossier(), [[100000]], '2026-11-05');
    irInvoice(null, [[7000]], '2026-11-06');

    $both = l2User([CrmPermissions::REVENUE_VIEW => null, Permissions::VIEW => null]);
    $hotel = irDas('Hôtellerie-restauration');

    $this->actingAs($both)->get(route('crm.revenue.index', ['period' => 'month', 'key' => '2026-11']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('columns.0.key', InvoicedRevenue::COLUMN)
            ->where('columns.0.label', 'Facturé')
            ->where('columns.0.url', route('finance.invoices.index', ['from' => '2026-11-01', 'to' => '2026-11-30']))
            ->where('columns.0.values.'.$hotel, 100000)
            ->where('columns.0.total', 107000));

    $crmOnly = l2User([CrmPermissions::REVENUE_VIEW => null]);
    $this->actingAs($crmOnly)->get(route('crm.revenue.index', ['period' => 'month', 'key' => '2026-11']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('columns', []));
});

it('shows the « CA facturé » of the Paris month next to the « CA signé » on the home page', function () {
    irInvoice(l2Dossier(), [[100000]], '2026-12-01');
    irInvoice(l2Dossier(), [[7000]], '2026-11-30');

    $this->actingAs(l2User([CrmPermissions::FICHES_VIEW => null, CrmPermissions::REVENUE_VIEW => null, Permissions::VIEW => null]))->get('/dashboard')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('commercial.revenue.columns', [[
                'label' => 'Facturé', 'total' => 100000,
                'url' => route('finance.invoices.index', ['from' => '2026-12-01', 'to' => '2026-12-31']),
            ]]));

    $this->actingAs(l2User([CrmPermissions::FICHES_VIEW => null, CrmPermissions::REVENUE_VIEW => null]))->get('/dashboard')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('commercial.revenue.columns', []));
});
