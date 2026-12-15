<?php

use App\Modules\Core\References\ReferenceList;
use App\Modules\Marches\Billing\BillableQuantities;
use App\Modules\Marches\SessionLots\SessionDues;
use App\Modules\Sessions\Sessions\SessionWriter;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/Support/marches.php';
require_once __DIR__.'/../Finance/Support/free.php';
require_once __DIR__.'/Support/billing.php';

beforeEach(function () {
    mkSetUp();
    $this->travelTo(CarbonImmutable::parse('2027-03-15 10:00', 'Europe/Paris'));
});

function msCancel($session, string $reason = 'Annulée par le commanditaire'): void
{
    app(SessionWriter::class)->cancel($session->refresh(), crmItem(ReferenceList::CancelReason, $reason)->id);
}

it('makes a linked session due from its first realised minute, whatever the number of trainees', function () {
    [$c, $lot] = msSessionLot();
    [$session, $seances, [$lea]] = msSession($lot);
    cnPresent($seances, $lea);

    $row = bqRow(BillableQuantities::forCommitment($c, null), $lot, $session, 'session');
    expect($row['due_quantity'])->toBe(1)->and($row['unit'])->toBe('session')->and($row['unit_price_cents'])->toBeNull()
        ->and($row['trainees'])->toBe([['enrolment_id' => $lea->id, 'minutes' => 180]])
        ->and(SessionDues::forLots([$lot->id])[$lot->id][$session->id])->toMatchArray(['state' => 'due', 'held' => 3, 'minutes' => 180]);
});

it('owes nothing for a linked session not started', function () {
    [$c, $lot] = msSessionLot();
    [$session] = msSession($lot);

    expect(BillableQuantities::forCommitment($c, null)['lots'])->toBe([])
        ->and(SessionDues::forLots([$lot->id])[$lot->id][$session->id]['state'])->toBe('planned');
});

it('proposes a session again after a total credit note', function () {
    [$c, $lot] = msSessionLot();
    [$session, $seances, [$lea]] = msSession($lot);
    cnPresent($seances, $lea);
    $key = "lot:{$lot->id}:session:{$session->id}:session";

    bqSettle($c, $key, 1, 'forfait');
    expect(bqRow(BillableQuantities::forCommitment($c, null), $lot, $session, 'session'))->toMatchArray(['due_quantity' => 0, 'settled' => 1]);

    bqSettle($c, $key, -1, 'avoir');
    expect(bqRow(BillableQuantities::forCommitment($c, null), $lot, $session, 'session'))->toMatchArray(['due_quantity' => 1, 'settled' => 0]);
});

it('owes the cancellation indemnity of a session cancelled by the buyer with no minute', function () {
    [$c, $lot] = msSessionLot();
    [$session] = msSession($lot);
    msCancel($session);

    $row = bqRow(BillableQuantities::forCommitment($c, null), $lot, $session, 'cancellation');
    expect($row['due_quantity'])->toBe(1)->and($row['unit'])->toBe('cancellation')->and($row['unit_price_cents'])->toBe(160000)
        ->and($row['trainees'])->toBe([])
        ->and(bqRow(BillableQuantities::forCommitment($c, null), $lot, $session, 'session'))->toBeNull()
        ->and(SessionDues::forLots([$lot->id])[$lot->id][$session->id])->toMatchArray(['state' => 'cancellation', 'held' => 0, 'cancelled_on' => '2027-03-15']);
});

it('owes no indemnity for a reason not ticked', function () {
    [$c, $lot] = msSessionLot();
    [$session] = msSession($lot);
    msCancel($session, 'Effectif insuffisant');

    expect(BillableQuantities::forCommitment($c, null)['lots'])->toBe([])
        ->and(SessionDues::forLots([$lot->id])[$lot->id][$session->id]['state'])->toBe('cancelled');
});

it('owes no indemnity without a rate', function () {
    [$c, $lot] = msSessionLot(rate: null);
    [$session] = msSession($lot);
    msCancel($session);

    expect(BillableQuantities::forCommitment($c, null)['lots'])->toBe([])
        ->and(SessionDues::forLots([$lot->id])[$lot->id][$session->id]['state'])->toBe('cancelled');
});

it('keeps the flat price of a started session cancelled afterwards', function () {
    [$c, $lot] = msSessionLot();
    [$session, $seances, [$lea]] = msSession($lot);
    cnPresent($seances, $lea);
    msCancel($session);

    $quantities = BillableQuantities::forCommitment($c, null);
    expect(bqRow($quantities, $lot, $session, 'session')['due_quantity'])->toBe(1)
        ->and(bqRow($quantities, $lot, $session, 'cancellation'))->toBeNull();
});

it('rounds the indemnity to the nearest cent', function () {
    [, $lot] = msSessionLot(rate: '12,5', price: '15 999,99');

    expect(SessionDues::indemnityCents($lot->fresh()))->toBe(200000)
        ->and(SessionDues::rateLabel('12.50'))->toBe('12,5 %')
        ->and(SessionDues::rateLabel('10.00'))->toBe('10 %');
});

it('ignores a trainee funding linked to a session lot', function () {
    [$c, $lot] = msSessionLot();
    [$session, $seances] = msSession($lot, []);
    [$lea] = bqFunded($c, $lot, $session, ['Léa']);
    cnPresent($seances, $lea);

    $rows = BillableQuantities::forCommitment($c, null)['lots'][$lot->id];
    expect(array_column($rows, 'match_key'))->toBe(["lot:{$lot->id}:session:{$session->id}:session"]);
});

it('reads the session dues in a fixed number of queries', function () {
    $count = function (array $lotIds): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        SessionDues::forLots($lotIds);
        $n = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $n;
    };
    [, $lot] = msSessionLot();
    foreach ([1, 2] as $i) {
        [, $seances, [$e]] = msSession($lot, ['A'.$i]);
        cnPresent($seances, $e);
    }
    $one = $count([$lot->id]);

    $lots = [$lot->id];
    foreach ([2, 3] as $n) {
        $other = mkCommitment(['reference' => 'R-'.$n]);
        $l = $other->lots()->firstOrFail();
        $l->forceFill(['unit_price' => '100.00', 'pricing_unit_id' => crmItem(ReferenceList::PricingUnit, 'Session (forfait)')->id])->save();
        foreach ([1, 2] as $i) {
            [$s, $seances, [$e]] = msSession($l, ['B'.$n.$i]);
            cnPresent($seances, $e);
        }
        msCancel($s);
        $lots[] = $l->id;
    }

    expect($count($lots))->toBe($one);
});
