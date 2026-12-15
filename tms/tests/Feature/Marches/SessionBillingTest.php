<?php

use App\Exceptions\UserFacingHttpException;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Finance\Invoices\Invoice;
use App\Modules\Finance\Invoices\InvoiceValidator;
use App\Modules\Finance\Public\CommitmentInvoices;
use App\Modules\Marches\Billing\BillingLocks;
use App\Modules\Marches\Billing\CommitmentBilling;
use App\Modules\Marches\Billing\MarchesDueCheck;
use App\Modules\Marches\Commitments\CommitmentWriter;
use App\Modules\Marches\Orders\OrderWriter;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

require_once __DIR__.'/Support/marches.php';
require_once __DIR__.'/../Finance/Support/free.php';
require_once __DIR__.'/../Finance/Support/invoices.php';
require_once __DIR__.'/Support/billing.php';

beforeEach(function () {
    mkSetUp();
    frGotenberg();
    $this->travelTo(CarbonImmutable::parse('2027-03-15 10:00', 'Europe/Paris'));
});

function sbOrder($c, $lot, array $sessions, ?string $billTo = null, string $number = 'BC-S1'): void
{
    app(OrderWriter::class)->save($c, ['lot_id' => $lot->id, 'number' => $number, 'ordered_on' => '2027-01-05', 'sessions' => 11,
        'session_ids' => array_map(fn ($s) => $s->id, $sessions), 'bill_to_organisation_id' => $billTo], admin());
}

function sbPreview($c): array
{
    return app(CommitmentBilling::class)->preview($c, ['kind' => 'places']);
}

function sbLotData($lot, array $overrides = []): array
{
    return ['id' => $lot->id, 'number' => '1', 'title' => 'MOAIJ', 'places' => null, 'unit_price' => '16 000,00',
        'pricing_unit_id' => crmItem(ReferenceList::PricingUnit, 'Session (forfait)')->id, 'hours' => null, 'training_ids' => [],
        'sessions' => 22, 'cancellation_rate' => '10', ...$overrides];
}

it('bills the due sessions of a lot at 16 000 € each, one invoice per recipient', function () {
    [$c, $lot] = msSessionLot();
    $cpam = mkBuyer('CPAM de Meurthe-et-Moselle');
    [$a, $b] = [msDue($lot, 'Léa'), msDue($lot, 'Marc')];
    msDue($lot, 'Inès');
    sbOrder($c, $lot, [$a, $b], $cpam);

    $p = sbPreview($c);
    expect($p['invoices'])->toHaveCount(2);
    $toCpam = collect($p['invoices'])->firstWhere('recipient_id', $cpam);
    expect($toCpam['total_ht_cents'])->toBe(3200000)->and($toCpam['buyer_reference'])->toBe('BC-S1')
        ->and($toCpam['recipient_label'])->toBe('CPAM de Meurthe-et-Moselle')
        ->and($toCpam['draft_key'])->toEndWith(':to:'.$cpam)
        ->and($toCpam['lines'][0])->toMatchArray(['unit' => 'session', 'quantity' => '1.00', 'unit_price_cents' => 1600000])
        ->and($toCpam['lines'][0]['label'])->toStartWith('Lot 1 – ');

    $made = app(CommitmentBilling::class)->draft($c, ['kind' => 'places'], admin());
    expect(Invoice::query()->whereKey(array_column($made, 'id'))->pluck('recipient_id')->all())->toEqualCanonicalizing([$cpam, $c->buyer_organisation_id]);
});

it('bills a session without order to the buyer with the market reference', function () {
    [$c, $lot] = msSessionLot();
    msDue($lot);

    $invoice = sbPreview($c)['invoices'][0];
    expect($invoice)->toMatchArray(['recipient_id' => $c->buyer_organisation_id, 'total_ht_cents' => 1600000, 'buyer_reference' => 'MOAIJ-2027'])
        ->and($invoice['draft_key'])->not->toContain(':to:');
});

it('adds the indemnity line of a session cancelled by the buyer', function () {
    [$c, $lot] = msSessionLot();
    [$d] = msSession($lot);
    msCancel($d);

    $invoice = sbPreview($c)['invoices'][0];
    expect($invoice['total_ht_cents'])->toBe(160000)
        ->and($invoice['lines'][0])->toMatchArray(['unit' => 'forfait', 'unit_price_cents' => 160000, 'match_key' => "lot:{$lot->id}:session:{$d->id}:cancellation"])
        ->and($invoice['lines'][0]['label'])->toStartWith('Indemnité d\'annulation (10 %) – ');
});

it('counts flat prices and indemnities in the schedule balance', function () {
    [$c, $lot] = msSessionLot('Avance – acomptes – solde');
    msDue($lot, 'Léa');
    msDue($lot, 'Marc');
    [$d] = msSession($lot);
    msCancel($d);

    $p = app(CommitmentBilling::class)->preview($c, ['kind' => 'balance']);
    expect($p['invoices'][0]['total_ht_cents'])->toBe(3360000);
});

it('freezes price, unit and rate once a session line is validated, and frees them after a total credit note', function () {
    [$c, $lot] = msSessionLot();
    $a = msDue($lot);
    $key = "lot:{$lot->id}:session:{$a->id}:session";
    bqSettle($c, $key, 1, 'forfait');

    foreach ([['unit_price' => '15 000,00'], ['cancellation_rate' => '20'], ['pricing_unit_id' => crmItem(ReferenceList::PricingUnit, 'Forfait')->id]] as $change) {
        $errors = [];
        try {
            app(CommitmentWriter::class)->saveLot($c, sbLotData($lot, $change), admin());
        } catch (ValidationException $e) {
            $errors = $e->errors();
        }
        expect(array_merge(...array_values($errors)))->toContain(BillingLocks::PRICING_LOCKED);
    }
    // Same values: saved.
    app(CommitmentWriter::class)->saveLot($c, sbLotData($lot, ['title' => 'MOAIJ 2027']), admin());

    bqSettle($c, $key, -1, 'avoir');
    expect(app(CommitmentWriter::class)->saveLot($c, sbLotData($lot, ['unit_price' => '15 000,00']), admin())->unit_price)->toBe('15000.00');
});

it('refuses validation when the session was invoiced since', function () {
    [$c, $lot] = msSessionLot();
    msDue($lot);
    [$first] = app(CommitmentBilling::class)->draft($c, ['kind' => 'places'], admin());
    $second = app(CommitmentInvoices::class)->draft(admin(), [
        'commitment_id' => $c->id, 'company_id' => frCompany()->id, 'recipient_id' => $c->buyer_organisation_id, 'draft_key' => 'autre',
    ], Invoice::query()->findOrFail($first['id'])->lines()->get()->map(fn ($l) => ['label' => $l->label, 'quantity' => '1', 'unit' => 'session',
        'unit_price_cents' => 1600000, 'match_key' => $l->match_key, 'match_quantity' => $l->match_quantity])->all());
    cbValidate($first);

    expect(fn () => app(InvoiceValidator::class)->validate(Invoice::query()->findOrFail($second['id']), frAccountant()))
        ->toThrow(UserFacingHttpException::class, MarchesDueCheck::SETTLED);
});

it('previews the billing in a fixed number of queries', function () {
    $count = function ($c): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        sbPreview($c);
        $n = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $n;
    };
    $cpam = mkBuyer('CPAM 54');
    [$c, $lot] = msSessionLot();
    sbOrder($c, $lot, [msDue($lot, 'A1'), msDue($lot, 'A2')], $cpam, 'BC-1');
    $small = $count($c);

    sbOrder($c, $lot, [msDue($lot, 'B1'), msDue($lot, 'B2'), msDue($lot, 'B3')], $cpam, 'BC-2');
    sbOrder($c, $lot, [msDue($lot, 'C1'), msDue($lot, 'C2')], null, 'BC-3');
    [$x] = msSession($lot, ['D1']);
    msCancel($x);

    expect($count($c))->toBe($small);
});
