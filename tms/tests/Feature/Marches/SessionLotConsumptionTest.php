<?php

use App\Modules\Marches\Alerts\CommitmentAlerts;
use App\Modules\Marches\Consumption\Consumption;
use App\Modules\Marches\Consumption\Labels;
use App\Modules\Marches\Orders\OrderWriter;
use App\Modules\Marches\Places\PlaceCounts;
use App\Modules\Marches\Reports\CommitmentReport;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/Support/marches.php';
require_once __DIR__.'/../Finance/Support/free.php';
require_once __DIR__.'/Support/billing.php';

beforeEach(function () {
    mkSetUp();
    $this->travelTo(CarbonImmutable::parse('2027-03-15 10:00', 'Europe/Paris'));
});

/** Two sessions due, one cancelled by the buyer, under an order of 11 sessions. */
function slcSeed(): array
{
    [$c, $lot] = msSessionLot();
    $a = msDue($lot, 'Léa');
    $b = msDue($lot, 'Marc');
    [$d] = msSession($lot, ['Inès']);
    msCancel($d);
    $order = app(OrderWriter::class)->save($c, ['lot_id' => $lot->id, 'number' => 'BC-S1', 'ordered_on' => '2027-01-05', 'sessions' => 11,
        'session_ids' => [$a->id, $b->id, $d->id]], admin());

    return [$c, $lot, $order];
}

it('counts a session lot in sessions and amounts', function () {
    [$c, $lot, $order] = slcSeed();

    $consumption = Consumption::forCommitments([$c->id])[$c->id];
    $counts = ['ordered' => 22, 'linked' => 3, 'due' => 2, 'cancelled_billed' => 1, 'amount_cents' => 3360000];
    expect($consumption['lots'][$lot->id]['sessions'])->toBe($counts)
        ->and($consumption['lots'][$lot->id]['total']['amount_cents'])->toBe(3360000)
        ->and($consumption['lots'][$lot->id]['total']['places'])->toBe(2)
        ->and($consumption['orders'][$order->id]['sessions'])->toBe([...$counts, 'ordered' => 11])
        ->and($consumption['commitment']['amount_cents'])->toBe(3360000)
        ->and(Labels::sessions($counts))->toBe('2 sessions réalisées sur 22 commandées · 1 annulée facturée · 33 600,00 €');
});

it('counts the trainees of linked sessions as places without funding', function () {
    [, $lot] = slcSeed();

    expect(PlaceCounts::forLots([$lot->id])[$lot->id]['entered'])->toBe(2)
        ->and(PlaceCounts::unfundedInSessions([$lot->id]))->toBe([])
        ->and(PlaceCounts::inSessions([$lot->id]))->toBe([]);
});

it('alerts when linked sessions exceed the ordered ones', function () {
    [$c, $lot] = msSessionLot();
    $sessions = [msDue($lot, 'A'), msDue($lot, 'B'), msDue($lot, 'C')];
    app(OrderWriter::class)->save($c, ['lot_id' => $lot->id, 'number' => 'BC-S1', 'ordered_on' => '2027-01-05', 'sessions' => 2,
        'session_ids' => array_map(fn ($s) => $s->id, $sessions)], admin());
    $lot->forceFill(['sessions' => 2])->save();

    $labels = array_column(CommitmentAlerts::for(new Collection([$c->fresh()]))[$c->id], 'label');
    expect($labels)->toContain('BC-S1 : 1 session de plus que commandé')
        ->and($labels)->toContain('Lot 1 : 1 session de plus que le lot');
});

it('reports sessions realised and cancelled billed', function () {
    [$c, $lot] = slcSeed();

    expect(CommitmentReport::for($c)['lots'][0]['sessions'])->toMatchArray(['due' => 2, 'cancelled_billed' => 1]);
    $csv = $this->actingAs(admin(twoFactor: true))->get("/marches/{$c->id}/bilan.csv")->streamedContent();
    [$head, $row] = array_map(fn ($l) => str_getcsv($l, ';'), array_slice(explode("\n", ltrim($csv, "\xEF\xBB\xBF")), 0, 2));
    $at = fn (string $col) => $row[array_search($col, $head, true)];
    expect($at('Sessions réalisées'))->toBe('2')->and($at('Sessions annulées facturées'))->toBe('1')
        ->and($at('Montant consommé'))->toBe('33 600,00');
});

it('reads the consumption of session lots in a fixed number of queries', function () {
    $count = function (string $id): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        Consumption::forCommitments([$id]);
        $n = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $n;
    };
    [$c, $lot] = msSessionLot();
    msDue($lot, 'A');
    $small = $count($c->id);
    foreach (['B', 'C', 'D'] as $n) {
        msDue($lot, $n);
    }

    expect($count($c->id))->toBe($small);
});
