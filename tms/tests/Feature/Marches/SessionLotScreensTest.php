<?php

use App\Modules\Marches\Blocks\SessionCommitmentBlock;
use App\Modules\Marches\Orders\OrderWriter;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/Support/marches.php';
require_once __DIR__.'/../Finance/Support/free.php';
require_once __DIR__.'/Support/billing.php';

beforeEach(function () {
    mkSetUp();
    $this->travelTo(CarbonImmutable::parse('2027-03-15 10:00', 'Europe/Paris'));
});

function slsOrder($c, $lot, array $sessions, ?string $billTo, string $number = 'BC-S1'): void
{
    app(OrderWriter::class)->save($c, ['lot_id' => $lot->id, 'number' => $number, 'ordered_on' => '2027-01-05', 'sessions' => 11,
        'session_ids' => array_map(fn ($s) => $s->id, $sessions), 'bill_to_organisation_id' => $billTo], admin());
}

it('shows a session lot and its multi-session order on the commitment page', function () {
    [$c, $lot] = msSessionLot();
    $cpam = mkBuyer('CPAM de Meurthe-et-Moselle');
    $a = msDue($lot);
    slsOrder($c, $lot, [$a], $cpam);

    $this->actingAs(admin(twoFactor: true))->get("/marches/{$c->id}")->assertOk()->assertInertia(fn (Assert $p) => $p
        ->where('lots.0.sessions_planned', 22)
        ->where('lots.0.cancellation_rate', '10')
        ->where('lots.0.consumption.sessions_label', '1 session réalisée sur 22 commandées · 16 000,00 €')
        ->where('lots.0.orders.0.session_ids', [$a->id])
        ->where('lots.0.orders.0.sessions', 11)
        ->where('lots.0.orders.0.sessions_list.0.id', $a->id)
        ->where('lots.0.orders.0.bill_to_organisation_id', $cpam)
        ->where('lots.0.orders.0.bill_to_label', 'CPAM de Meurthe-et-Moselle')
        ->where('lots.0.orders.0.sessions_label', '1 session réalisée sur 11 commandées · 16 000,00 €')
        ->has('options.bill_to'));
});

it('shows the indemnity due and the order on the block of a cancelled session', function () {
    [$c, $lot] = msSessionLot();
    $cpam = mkBuyer('CPAM de Meurthe-et-Moselle');
    [$d] = msSession($lot);
    slsOrder($c, $lot, [$d], $cpam);
    msCancel($d);

    $linked = SessionCommitmentBlock::for($d->id, admin())['props']['linked'];
    expect($linked['session_due'])->toBe(['state' => 'cancellation', 'label' => 'Indemnité due : 1 600,00 €'])
        ->and($linked['order']['number'])->toBe('BC-S1')
        ->and($linked['order']['bill_to'])->toBe('CPAM de Meurthe-et-Moselle')
        ->and($linked['funding_plan'])->toBeNull();

    $a = msDue($lot, 'Marc');
    expect(SessionCommitmentBlock::for($a->id, admin())['props']['linked']['session_due'])->toBe(['state' => 'due', 'label' => 'Forfait dû : 16 000,00 €']);
});

it('reads the commitment page in a fixed number of queries', function () {
    $count = function (string $id): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get("/marches/{$id}")->assertOk();
        $n = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $n;
    };
    $this->actingAs(admin(twoFactor: true));
    $cpam = mkBuyer('CPAM 54');
    [$c, $lot] = msSessionLot();
    slsOrder($c, $lot, [msDue($lot, 'A')], $cpam, 'BC-1');
    $count($c->id); // caches (permissions, settings) filled by the first request
    $one = $count($c->id);
    slsOrder($c, $lot, [msDue($lot, 'B'), msDue($lot, 'C')], $cpam, 'BC-2');
    slsOrder($c, $lot, [msDue($lot, 'D')], null, 'BC-3');

    expect($count($c->id))->toBe($one);
});
