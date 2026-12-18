<?php

use App\Exceptions\UserFacingHttpException;
use App\Modules\Finance\Invoices\Invoice;
use App\Modules\Finance\Invoices\InvoiceLine;
use App\Modules\Finance\Invoices\InvoiceTotals;
use App\Modules\Finance\Public\InstalmentInvoices;
use App\Modules\Sessions\Fundings\Funding;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

require_once __DIR__.'/../Sessions/Support/lot2a.php';
require_once __DIR__.'/../Sessions/Support/planning.php';
require_once __DIR__.'/Support/invoices.php';

beforeEach(function () {
    plSetUp();
    $this->travelTo(CarbonImmutable::parse('2026-11-17 10:00', 'Europe/Paris'));
});

/**
 * @return array{0: array<string, mixed>, 1: list<array<string, mixed>>}
 */
function instalmentInput(array $x, string $key = 'opco:x:1', int $cents = 250000): array
{
    return [
        ['dossier_id' => $x['dossier']->id, 'funding_id' => $x['funding']->id, 'draft_key' => $key, 'period_from' => '2026-09-01', 'period_to' => '2026-12-31'],
        [['label' => 'Pédagogie', 'description' => 'Dossier OPCO 2027-APP-1, échéance 1', 'unit_price_cents' => $cents, 'match_key' => 'opco:PEDAGOGIE']],
    ];
}

it('drafts an instalment invoice to the funder on the dossier, one free line per share', function () {
    $x = fiSeed();
    [$header, $lines] = instalmentInput($x);

    $r = app(InstalmentInvoices::class)->draft(fiManager(), $header, $lines);

    $i = Invoice::query()->findOrFail($r['id']);
    $line = InvoiceLine::query()->where('invoice_id', $i->id)->sole();
    expect($r['url'])->toBe('/finance/invoices/'.$i->id)
        ->and($i->origin)->toBe('dossier')->and($i->dossier_id)->toBe($x['dossier']->id)->and($i->funding_id)->toBe($x['funding']->id)
        ->and($i->recipient_type)->toBe('organisation')->and($i->recipient_id)->toBe($x['funding']->funder_organisation_id)
        ->and($i->draft_key)->toBe('opco:x:1')->and($i->total_ht_cents)->toBe(250000)->and($i->total_ttc_cents)->toBe(250000)
        ->and($i->rhythm)->toBe(Invoice::RHYTHM_INSTALMENT)->and($i->basis)->toBe('instalment')->and($i->isInstalment())->toBeTrue()
        ->and($i->period_from?->toDateString())->toBe('2026-09-01')
        ->and($line->kind)->toBe(InvoiceLine::FREE)->and($line->unit)->toBe('forfait')->and((string) $line->quantity)->toStartWith('1')
        ->and($line->match_key)->toBe('opco:PEDAGOGIE')->and($line->description)->toBe('Dossier OPCO 2027-APP-1, échéance 1');
});

it('keeps one open draft per instalment, two instalments at once', function () {
    $x = fiSeed();
    $s = app(InstalmentInvoices::class);
    $s->draft(fiManager(), ...instalmentInput($x, 'opco:x:1'));
    $s->draft(fiManager(), ...instalmentInput($x, 'opco:x:2'));

    expect(Invoice::query()->where('funding_id', $x['funding']->id)->count())->toBe(2)
        ->and(fn () => $s->draft(fiManager(), ...instalmentInput($x, 'opco:x:1')))
        ->toThrow(ValidationException::class, 'Un brouillon est déjà ouvert pour cette échéance.');
});

it('leaves the ordinary draft of the funder possible beside the instalment drafts', function () {
    $x = fiSeed();
    app(InstalmentInvoices::class)->draft(fiManager(), ...instalmentInput($x));

    $ordinary = fiDrafts()->manual(fiManager(), $x['dossier']->id, 'funding:'.$x['funding']->id);

    expect($ordinary->draft_key)->toBeNull()->and($ordinary->isInstalment())->toBeFalse()
        ->and(Invoice::query()->where('funding_id', $x['funding']->id)->where('status', 'draft')->count())->toBe(2);
});

it('refuses a funding not agreed or without agreement number', function () {
    $x = fiSeed();
    $s = app(InstalmentInvoices::class);
    Funding::query()->whereKey($x['funding']->id)->update(['agreement_number' => null]);
    expect(fn () => $s->draft(fiManager(), ...instalmentInput($x)))->toThrow(ValidationException::class, 'Indiquez le numéro d\'accord');

    Funding::query()->whereKey($x['funding']->id)->update(['agreement_number' => 'PEC-42', 'status' => 'requested']);
    expect(fn () => $s->draft(fiManager(), ...instalmentInput($x)))->toThrow(ValidationException::class);

    [$header, $lines] = instalmentInput($x);
    $header['funding_id'] = fiSeed(opco: true)['funding']->id; // a funding of another dossier
    expect(fn () => $s->draft(fiManager(), $header, $lines))->toThrow(ValidationException::class);
});

it('forbids a user without finance.invoices.manage on the dossier', function () {
    $x = fiSeed();

    expect(fn () => app(InstalmentInvoices::class)->draft(userWithPermissions([]), ...instalmentInput($x)))
        ->toThrow(UserFacingHttpException::class);
});

it('drafts without author for the synchronisation', function () {
    $x = fiSeed();

    $r = app(InstalmentInvoices::class)->draft(null, ...instalmentInput($x));

    expect(Invoice::query()->findOrFail($r['id'])->created_by)->toBeNull();
});

it('tells what each instalment key of a funding has invoiced, credit notes deducted', function () {
    $x = fiSeed();
    $s = app(InstalmentInvoices::class);
    $one = Invoice::query()->findOrFail($s->draft(fiManager(), ...instalmentInput($x, 'opco:x:1', 100000))['id']);
    $s->draft(fiManager(), ...instalmentInput($x, 'opco:x:2', 50000));
    fiValidate($one);
    $credit = Invoice::query()->create([
        'company_id' => $one->company_id, 'kind' => Invoice::CREDIT_NOTE, 'origin' => Invoice::ORIGIN_DOSSIER, 'dossier_id' => $one->dossier_id,
        'funding_id' => $one->funding_id, 'recipient_type' => $one->recipient_type, 'recipient_id' => $one->recipient_id,
        'corrected_invoice_id' => $one->id, 'rhythm' => 'instalment', 'basis' => 'instalment',
    ]);
    InvoiceLine::query()->create(['invoice_id' => $credit->id, 'position' => 0, 'kind' => InvoiceLine::FREE, 'label' => 'Avoir',
        'quantity' => '1', 'unit_price_cents' => -30000, 'vat_rate' => '0.00', 'total_ht_cents' => -30000]);
    InvoiceTotals::apply($credit, $x['dossier']->company);
    $credit->save();
    fiValidate($credit);

    $invoiced = InstalmentInvoices::invoiced([$x['funding']->id]);

    expect($invoiced[$x['funding']->id]['opco:x:1'])->toMatchArray(['invoice_id' => $one->id, 'status' => 'validated', 'net_ht_cents' => 70000])
        ->and($invoiced[$x['funding']->id]['opco:x:2'])->toMatchArray(['status' => 'draft', 'net_ht_cents' => 50000, 'number' => null]);
});
