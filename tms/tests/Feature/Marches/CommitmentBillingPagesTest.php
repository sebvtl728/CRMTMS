<?php

use App\Modules\Core\Access\AccessScope;
use App\Modules\Finance\Invoices\CreditNotes;
use App\Modules\Finance\Invoices\Invoice;
use App\Modules\Finance\Invoices\InvoicePdf;
use App\Modules\Finance\Permissions as FinancePermissions;
use App\Modules\Marches\Billing\CommitmentBilling;
use App\Modules\Marches\Permissions;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/Support/marches.php';
require_once __DIR__.'/../Finance/Support/free.php';
require_once __DIR__.'/Support/billing.php';

beforeEach(function () {
    mkSetUp();
    frGotenberg();
    $this->travelTo(CarbonImmutable::parse('2027-03-15 10:00', 'Europe/Paris'));
});

it('shows the billing section of a commitment: mode, pieces, open draft, actions, warnings', function () {
    [$c] = cbSeed();
    $draft = app(CommitmentBilling::class)->draft($c, ['kind' => 'period', 'from' => '2027-01', 'to' => '2027-01'], admin())[0];

    $this->actingAs(admin(twoFactor: true))->get("/marches/{$c->id}")->assertOk()->assertInertia(fn (Assert $p) => $p
        ->component('marches/show')
        ->where('billing.mode', 'lot_hours')
        ->where('billing.company_id', $c->company_id)
        ->where('billing.can_bill', true)
        ->where('billing.amounts_visible', true)
        ->where('billing.actions', ['period', 'places'])
        ->has('billing.documents', 1)
        ->where('billing.documents.0.id', $draft['id'])
        ->where('billing.documents.0.status', 'draft')
        ->where('billing.documents.0.label', 'Marché n° 2026-FOR-012 – lot 1 – janvier 2027')
        ->where('billing.documents.0.total_ht', '693,75 €')
        ->where('billing.documents.0.url', $draft['url'])
        ->where('billing.installments', [])
        ->has('billing.warnings')
        ->has('billing.companies'));
});

it('hides the amounts without reading every invoice, and the billing button without managing them', function () {
    [$c] = cbSeed();
    app(CommitmentBilling::class)->draft($c, ['kind' => 'period', 'from' => '2027-01', 'to' => '2027-01'], admin());
    $user = l2User([Permissions::VIEW => null, Permissions::MANAGE => null, FinancePermissions::VIEW => AccessScope::Own]);

    $this->actingAs($user)->get("/marches/{$c->id}")->assertOk()->assertInertia(fn (Assert $p) => $p
        ->where('billing.can_bill', false)
        ->where('billing.amounts_visible', false)
        ->where('billing.documents.0.total_ht', null)
        ->where('billing.documents.0.remaining', null)
        ->where('billing.documents.0.url', null));
});

it('creates the drafts from the commitment page and opens the Finance draft', function () {
    [$c] = cbSeed();

    $this->actingAs(admin(twoFactor: true))
        ->post("/marches/{$c->id}/billing", ['kind' => 'period', 'from' => '2027-01', 'to' => '2027-01'])
        ->assertRedirect('/finance/invoices/'.Invoice::query()->where('commitment_id', $c->id)->value('id'));
    $this->post("/marches/{$c->id}/billing", ['kind' => 'period', 'from' => '2027-01', 'to' => '2027-01'])->assertSessionHasErrors();
});

it('refuses to bill without managing every invoice', function () {
    [$c] = cbSeed();
    $user = l2User([Permissions::VIEW => null, Permissions::MANAGE => null, FinancePermissions::VIEW => null, FinancePermissions::MANAGE => AccessScope::Own]);

    $this->actingAs($user)->post("/marches/{$c->id}/billing", ['kind' => 'period', 'from' => '2027-01', 'to' => '2027-01'])->assertForbidden();
    expect(Invoice::query()->where('commitment_id', $c->id)->exists())->toBeFalse();
});

it('saves the schedule from the commitment page', function () {
    [$c] = cbSeed('Avance – acomptes – solde');
    $c->forceFill(['max_amount' => '1000.00'])->save();

    $this->actingAs(admin(twoFactor: true))->put("/marches/{$c->id}/installments", ['installments' => [
        ['label' => 'Avance', 'due_on' => '2027-01-15', 'amount' => '300,00', 'percent' => null],
    ]])->assertRedirect();
    expect($c->installments()->count())->toBe(1);
});

it('appends the trainees and their hours to the PDF of a period invoice (same PDF)', function () {
    [$c] = cbSeed();
    $draft = app(CommitmentBilling::class)->draft($c, ['kind' => 'period', 'from' => '2027-01', 'to' => '2027-01'], admin())[0];

    $html = app(InvoicePdf::class)->html(Invoice::query()->findOrFail($draft['id']));

    expect($html)->toContain('Annexe')->toContain('LÉA')->toContain('37,50');
});

it('renders the commitment page in a bounded number of queries whatever its pieces', function () {
    [$c] = cbSeed();
    $count = function () use ($c): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get("/marches/{$c->id}")->assertOk();
        $n = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $n;
    };
    $this->actingAs(admin(twoFactor: true));
    $draft = app(CommitmentBilling::class)->draft($c, ['kind' => 'period', 'from' => '2027-01', 'to' => '2027-01'], admin())[0];
    $invoice = cbValidate($draft);
    $accountant = frAccountant();
    $count();
    $one = $count();
    app(CreditNotes::class)->create($accountant, $invoice);

    expect($count())->toBe($one);
});

it('filters the invoice list of Finance by the origin « marché »', function () {
    [$c] = cbSeed();
    $draft = app(CommitmentBilling::class)->draft($c, ['kind' => 'period', 'from' => '2027-01', 'to' => '2027-01'], admin())[0];

    $this->actingAs(admin(twoFactor: true))->get('/finance/invoices?origin=commitment')->assertOk()->assertInertia(fn (Assert $p) => $p
        ->where('filters.origin', 'commitment')
        ->has('invoices.data', 1)
        ->where('invoices.data.0.id', $draft['id'])
        ->has('options.origin'));
    $this->get('/finance/invoices?origin=dossier')->assertInertia(fn (Assert $p) => $p->has('invoices.data', 0));
});
