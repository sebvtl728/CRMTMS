<?php

use App\Modules\Core\References\ReferenceList;
use App\Modules\Marches\Commitments\CommitmentWriter;
use App\Modules\Marches\Places\PlaceCounts;
use App\Modules\Marches\Reports\CommitmentReport;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/Support/marches.php';

beforeEach(function () {
    mkSetUp();
    $this->travelTo(CarbonImmutable::parse('2026-12-12 10:00', 'Europe/Paris'));
});

/** A second lot of $c, without bought places. */
function rpSecondLot($c)
{
    return app(CommitmentWriter::class)->saveLot($c, [
        'number' => '2', 'title' => 'Lot « Cuisine ; service »', 'places' => null, 'unit_price' => null,
        'pricing_unit_id' => null, 'hours' => null, 'training_ids' => [],
    ], admin());
}

it('reports each lot of a commitment with the same figures as its page, and their total', function () {
    $c = mkCommitment();
    $lot = mkLot($c, 12);
    [$session, $seances] = cnSession(['2026-09-02', '2026-09-03']);
    [$lea, $tom] = cnFunded($c, $lot, $session, ['Léa', 'Tom']);
    cnPresent($seances, $lea);
    cnPresent([$seances[0]], $tom);
    cnOrder($c, $lot, $session);
    $second = rpSecondLot($c);

    $report = CommitmentReport::for($c->fresh());

    expect($report['header'])->toMatchArray([
        'reference' => '2026-FOR-012', 'title' => 'Formations qualifiantes hôtellerie 2027', 'buyer' => 'Région Grand Est',
        'type' => 'Marché', 'billing_mode' => 'Global par lot', 'starts_on' => '2027-01-01', 'ends_on' => '2027-12-31', 'as_of' => '2026-12-12',
    ]);
    expect($report['lots'])->toHaveCount(2);
    $first = $report['lots'][0];
    expect($first)->toMatchArray(['number' => '1', 'title' => 'Lot unique', 'places' => PlaceCounts::forLots([$lot->id])[$lot->id]])
        ->and($first['ordered'])->toBe(['places' => 10, 'minutes' => 1800, 'amount_cents' => 45000])
        ->and($first['consumed'])->toBe(['places' => 2, 'minutes' => 540, 'amount_cents' => 13500])
        ->and($first['prescribers'])->toHaveCount(1)
        ->and($first['prescribers'][0])->toMatchArray(['label' => 'Sans prescription', 'oriented' => 2, 'entered' => 2, 'exited' => 2])
        ->and($first['exits']['at_exit']['none'])->toBe(2);
    expect($report['lots'][1])->toMatchArray(['number' => '2', 'title' => 'Lot « Cuisine ; service »'])
        ->and($report['lots'][1]['places']['bought'])->toBeNull();

    // A lot without bought places: no misleading partial sum.
    expect($report['total']['places']['bought'])->toBeNull()
        ->and($report['total']['places']['entered'])->toBe(2)
        ->and($report['total']['consumed'])->toBe(['places' => 2, 'minutes' => 540, 'amount_cents' => 13500])
        ->and($report['total']['exits']['at_exit']['none'])->toBe(2);
});

it('reports a commitment in a fixed number of queries, whatever its lots and trainees', function () {
    $c = mkCommitment();
    $lot = mkLot($c, 12);
    [$session] = cnSession();
    cnFunded($c, $lot, $session, ['Léa']);
    $count = function () use ($c): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        CommitmentReport::for($c->fresh());

        return count(DB::getQueryLog());
    };
    $one = $count();
    rpSecondLot($c);
    [$other] = cnSession(['2026-09-10']);
    cnFunded($c, $lot, $other, ['Tom', 'Zoé']);
    expect($count())->toBe($one);
});
