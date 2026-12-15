<?php

use App\Exceptions\UserFacingHttpException;
use App\Modules\Finance\Invoices\Due;
use App\Modules\Finance\Invoices\Invoice;
use App\Modules\Finance\Invoices\InvoiceValidator;
use App\Modules\Finance\Plans\BillingBlock;
use App\Modules\Finance\Public\InvoicedElsewhere;
use Carbon\CarbonImmutable;

require_once __DIR__.'/../Sessions/Support/lot2a.php';
require_once __DIR__.'/../Sessions/Support/planning.php';
require_once __DIR__.'/Support/free.php';
require_once __DIR__.'/Support/invoices.php';

beforeEach(function () {
    plSetUp();
    fakeImportDisk();
    frGotenberg();
    $this->travelTo(CarbonImmutable::parse('2026-11-16 10:00', 'Europe/Paris'));
});

afterEach(fn () => InvoicedElsewhere::flush());

/** Marks $fundingId invoiced from a public commitment (what Marches declares). */
function ieMarket(string $fundingId): void
{
    InvoicedElsewhere::register('test', fn (array $ids) => in_array($fundingId, $ids, true) ? [$fundingId => 'Marché n° 2026-12 – lot 1'] : []);
}

it('removes the market part from the dossier due without charging the contractor', function () {
    $x = fiSeed();
    ieMarket($x['funding']->id);

    $rows = fiDue($x['dossier']->id);
    // B = 428,57 € ; Région (market) 257,14 € ; contractor 171,43 €, never more.
    expect(array_keys($rows))->toBe(['contractor'])
        ->and($rows['contractor']['total_cents'])->toBe(17143);
    $split = collect($rows['contractor']['split'])->firstWhere('role', 'funder');
    expect($split['market_billed'])->toBe('Marché n° 2026-12 – lot 1');
});

it('mentions the market on the contractor invoice', function () {
    $x = fiSeed();
    ieMarket($x['funding']->id);

    $labels = array_column(fiDue($x['dossier']->id)['contractor']['lines'], 'label');
    expect(collect($labels)->contains(fn (string $l) => str_starts_with($l, 'Facturé au marché : Marché n° 2026-12 – lot 1')))->toBeTrue()
        ->and(collect($labels)->contains(fn (string $l) => str_starts_with($l, 'Part réglée par')))->toBeFalse();
});

it('proposes no credit note for a market part already invoiced on the dossier', function () {
    $x = fiSeed();
    $key = 'funding:'.$x['funding']->id;
    fiValidate(fiDrafts()->manual(fiManager(), $x['dossier']->id, $key));
    ieMarket($x['funding']->id);

    expect(fiDue($x['dossier']->id))->not->toHaveKey($key);
});

it('refuses to validate a dossier draft that became market-billed', function () {
    $x = fiSeed();
    $user = fiManager();
    $draft = fiDrafts()->manual($user, $x['dossier']->id, 'funding:'.$x['funding']->id);
    ieMarket($x['funding']->id);

    expect(fn () => app(InvoiceValidator::class)->validate($draft, $user))
        ->toThrow(fn (UserFacingHttpException $e) => expect($e->getStatusCode())->toBe(409));
    expect($draft->fresh()->status->value)->toBe('draft')->and(Invoice::query()->whereNotNull('number')->count())->toBe(0);
});

it('shows the market funding on the dossier billing block, not as a direct funding', function () {
    $x = fiSeed();
    ieMarket($x['funding']->id);

    $props = BillingBlock::for($x['dossier']->id, fiManager())['props'];
    expect($props['direct_fundings'])->toBe([])
        ->and($props['market_fundings'][0]['mention'])->toBe('Marché n° 2026-12 – lot 1');
});

/** Marks these sessions invoiced by a market (what Marches declares for « session » lots). */
function ieSessions(array $sessionIds): void
{
    InvoicedElsewhere::registerSessions('test', fn (array $ids) => array_fill_keys(array_values(array_intersect($ids, $sessionIds)), 'Facturé par le marché n° 2026-12 – lot 1'));
}

it('takes a whole dossier out of the due when all its sessions are market billed', function () {
    $x = fiSeed();
    ieSessions([$x['session']->id]);

    expect(fiDue($x['dossier']->id))->toBe([])
        ->and(BillingBlock::for($x['dossier']->id, fiManager())['props']['market_dossier'])->toBe('Facturé par le marché n° 2026-12 – lot 1');
});

it('keeps billing a dossier with a session outside the session lot', function () {
    $x = fiSeed();
    l2Enrol($x['dossier'], plSession('2026-09-01', '2026-09-30'), makePerson('Martin', ['first_name' => 'Marc']));
    // The other session is not over: the dossier waits (« soon »), it is not taken out.
    $due = fn () => app(Due::class)->forDossier($x['dossier']->id);
    $before = $due();
    ieSessions([$x['session']->id]);

    expect($due())->toBe($before)->and($before['soon'])->not->toBe([])
        ->and(BillingBlock::for($x['dossier']->id, fiManager())['props']['market_dossier'])->toBeNull();
});

it('refuses to validate a dossier draft that became market billed by its sessions', function () {
    $x = fiSeed();
    $user = fiManager();
    $draft = fiDrafts()->manual($user, $x['dossier']->id, Invoice::CONTRACTOR);
    ieSessions([$x['session']->id]);

    expect(fn () => app(InvoiceValidator::class)->validate($draft, $user))
        ->toThrow(fn (UserFacingHttpException $e) => expect($e->getStatusCode())->toBe(409));
});
