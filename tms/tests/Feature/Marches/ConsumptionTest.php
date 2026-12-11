<?php

use App\Modules\Core\References\ReferenceList;
use App\Modules\Marches\Commitments\CommitmentWriter;
use App\Modules\Marches\Consumption\Consumption;
use App\Modules\Marches\Links\FundingLinks;
use App\Modules\Marches\Links\SessionLinks;
use App\Modules\Sessions\Dossiers\Dossier;
use App\Modules\Sessions\Enrolments\Enrolment;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/Support/marches.php';

beforeEach(function () {
    mkSetUp();
});

it('counts the realised hours and amount of the funded trainees of an order, once per enrolment', function () {
    $c = mkCommitment();
    $lot = mkLot($c, 20);
    [$session, $seances] = cnSession(['2026-09-02', '2026-09-03']);
    [$lea, $tom] = cnFunded($c, $lot, $session, ['Léa', 'Tom']);
    cnPresent($seances, $lea);
    cnPresent([$seances[0]], $tom);
    $dossier = Enrolment::query()->findOrFail($lea->id)->dossier_id;
    app(FundingLinks::class)->attach($lot, l2Funding(Dossier::query()->findOrFail($dossier), ['funder_organisation_id' => $c->buyer_organisation_id])->id, admin());
    $order = cnOrder($c, $lot, $session);

    $consumption = Consumption::forCommitments([$c->id])[$c->id];

    // 15,00 € per trainee hour: 9 h → 135,00 €
    expect($consumption['orders'][$order])->toBe(['places' => 2, 'minutes' => 540, 'amount_cents' => 13500])
        ->and($consumption['lots'][$lot->id]['total'])->toBe(['places' => 2, 'minutes' => 540, 'amount_cents' => 13500])
        ->and($consumption['lots'][$lot->id]['under_orders'])->toBe(['places' => 2, 'minutes' => 540, 'amount_cents' => 13500])
        ->and($consumption['lots'][$lot->id]['ordered'])->toBe(['places' => 10, 'minutes' => 1800, 'amount_cents' => 45000])
        ->and($consumption['commitment'])->toBe(['places' => 2, 'minutes' => 540, 'amount_cents' => 13500]);
});

it('never counts the hours of a cancelled or waitlisted enrolment', function () {
    $c = mkCommitment();
    $lot = mkLot($c, 20);
    [$session, $seances] = cnSession();
    [$lea, $tom, $zoe] = cnFunded($c, $lot, $session, ['Léa', 'Tom', 'Zoé']);
    cnPresent($seances, $lea);
    cnPresent($seances, $tom);
    cnPresent($seances, $zoe);
    Enrolment::query()->whereKey($tom->id)->update(['status' => 'cancelled']);
    Enrolment::query()->whereKey($zoe->id)->update(['status' => 'waitlisted', 'waitlist_position' => 1]);

    expect(Consumption::forCommitments([$c->id])[$c->id]['lots'][$lot->id]['total'])->toBe(['places' => 1, 'minutes' => 180, 'amount_cents' => 4500]);
});

it('splits the trainees under orders from the whole lot and lists the sessions without an order', function () {
    $c = mkCommitment();
    $lot = mkLot($c, 20);
    [$ordered, $s1] = cnSession();
    [$free, $s2] = cnSession();
    [$a] = cnFunded($c, $lot, $ordered, ['A']);
    [$b] = cnFunded($c, $lot, $free, ['B']);
    cnPresent($s1, $a);
    cnPresent($s2, $b);
    cnOrder($c, $lot, $ordered);
    app(SessionLinks::class)->attach($lot, $free->id, admin());

    $lotConsumption = Consumption::forCommitments([$c->id])[$c->id]['lots'][$lot->id];

    expect($lotConsumption['total']['minutes'])->toBe(360)
        ->and($lotConsumption['under_orders']['minutes'])->toBe(180)
        ->and($lotConsumption['without_order'])->toBe([$free->id => 1]);
});

it('compares each ordered quantity only with the trainees of the orders that give it', function () {
    $c = mkCommitment();
    $lot = mkLot($c, 20);
    [$s1, $seances1] = cnSession();
    [$s2, $seances2] = cnSession();
    $first = cnFunded($c, $lot, $s1, ['A', 'B']);
    $second = cnFunded($c, $lot, $s2, ['C', 'D', 'E']);
    foreach ([...$first, ...$second] as $i => $e) {
        cnPresent($i < 2 ? $seances1 : $seances2, $e);
    }
    cnOrder($c, $lot, $s1, ['places' => 2, 'hours' => null, 'amount' => null]);
    cnOrder($c, $lot, $s2, ['places' => null, 'hours' => '9', 'amount' => '100,00']);

    $lotConsumption = Consumption::forCommitments([$c->id])[$c->id]['lots'][$lot->id];

    // places: only the 2 trainees of the order giving places; hours and amount: only the 3 of the other
    expect($lotConsumption['ordered'])->toBe(['places' => 2, 'minutes' => 540, 'amount_cents' => 10000])
        ->and($lotConsumption['under_orders'])->toBe(['places' => 2, 'minutes' => 540, 'amount_cents' => 13500]);
});

it('prices per place, and leaves a flat or unpriced lot without an amount', function () {
    $c = mkCommitment();
    $lot = mkLot($c, 20);
    app(CommitmentWriter::class)->saveLot($c, ['id' => $lot->id, 'number' => '1', 'title' => 'Lot unique', 'places' => 20, 'unit_price' => '1 200,00',
        'pricing_unit_id' => crmItem(ReferenceList::PricingUnit, 'Place')->id], admin());
    [$session] = cnSession();
    cnFunded($c, $lot, $session, ['A', 'B']);
    $flat = mkCommitment(['reference' => 'FORFAIT']);
    $flatLot = mkLot($flat, 5);
    app(CommitmentWriter::class)->saveLot($flat, ['id' => $flatLot->id, 'number' => '1', 'title' => 'Lot unique', 'unit_price' => '9 000,00',
        'pricing_unit_id' => crmItem(ReferenceList::PricingUnit, 'Forfait')->id], admin());
    [$other] = cnSession();
    cnFunded($flat, $flatLot, $other, ['C']);

    $all = Consumption::forCommitments([$c->id, $flat->id]);

    expect($all[$c->id]['lots'][$lot->id]['total']['amount_cents'])->toBe(240000)
        ->and($all[$flat->id]['lots'][$flatLot->id]['total'])->toBe(['places' => 1, 'minutes' => 0, 'amount_cents' => null])
        ->and($all[$flat->id]['commitment']['amount_cents'])->toBeNull();
});

it('gives zero to an order whose session has no funded trainee', function () {
    $c = mkCommitment();
    $lot = mkLot($c, 20);
    [$session, $seances] = cnSession();
    $e = l2Enrol(l2Dossier(), $session, cnPerson('Seul'));
    cnPresent($seances, $e);
    $order = cnOrder($c, $lot, $session);

    expect(Consumption::forCommitments([$c->id])[$c->id]['orders'][$order])->toBe(['places' => 0, 'minutes' => 0, 'amount_cents' => 0]);
});

it('ignores a funding whose funder changed', function () {
    $c = mkCommitment();
    $lot = mkLot($c, 20);
    [$session, $seances] = cnSession();
    [$e] = cnFunded($c, $lot, $session, ['A']);
    cnPresent($seances, $e);
    DB::table('fundings')->update(['funder_organisation_id' => mkBuyer('OPCO Mobilités')]);

    expect(Consumption::forCommitments([$c->id])[$c->id]['lots'][$lot->id]['total'])->toBe(['places' => 0, 'minutes' => 0, 'amount_cents' => 0]);
});

it('runs in a bounded number of queries whatever the number of orders', function () {
    $c = mkCommitment();
    $lot = mkLot($c, 200);
    foreach (range(1, 2) as $i) {
        [$session, $seances] = cnSession();
        [$e] = cnFunded($c, $lot, $session, ["P$i"]);
        cnPresent($seances, $e);
        cnOrder($c, $lot, $session);
    }
    Consumption::forCommitments([$c->id]);
    DB::enableQueryLog();
    Consumption::forCommitments([$c->id]);
    $few = count(DB::getQueryLog());
    DB::disableQueryLog();

    foreach (range(3, 8) as $i) {
        [$session, $seances] = cnSession();
        [$e] = cnFunded($c, $lot, $session, ["P$i"]);
        cnPresent($seances, $e);
        cnOrder($c, $lot, $session);
    }
    DB::enableQueryLog();
    DB::flushQueryLog();
    Consumption::forCommitments([$c->id]);

    expect(count(DB::getQueryLog()))->toBe($few);
});
