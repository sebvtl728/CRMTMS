<?php

use App\Modules\Core\References\ReferenceList;
use App\Modules\Crm\People\Person;
use App\Modules\Marches\Commitments\CommitmentWriter;
use App\Modules\Marches\Links\FundingLinks;
use App\Modules\Marches\Links\SessionLinks;
use App\Modules\Marches\Places\PlaceCounts;
use App\Modules\Sessions\Enrolments\Enrolment;
use App\Modules\Sessions\Enrolments\Enrolments;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/Support/marches.php';

beforeEach(function () {
    mkSetUp();
});

function mkTrainee(string $last): Person
{
    return Person::query()->create(['last_name' => $last, 'first_name' => 'Test', 'is_individual' => true]);
}

function mkState(Enrolment $e, string $status): void
{
    if ($status === 'abandoned') {
        app(Enrolments::class)->abandon($e->fresh(), CarbonImmutable::parse('2026-12-08'), crmItem(ReferenceList::AbandonReason, 'Démission')->id);

        return;
    }
    Enrolment::query()->whereKey($e->id)->update(['status' => $status, 'waitlist_position' => $status === 'waitlisted' ? 1 : null]);
}

it('counts confirmed and abandoned trainees, waitlisted apart, never cancelled ones', function () {
    $c = mkCommitment();
    $lot = mkLot($c, 10);
    $session = l2Session();
    $dossier = l2Dossier();
    $e = collect(['A', 'B', 'C', 'D', 'E'])->map(fn ($n) => l2Enrol($dossier, $session, mkTrainee($n)));
    mkState($e[1], 'confirmed');
    mkState($e[2], 'abandoned');
    mkState($e[3], 'waitlisted');
    mkState($e[4], 'cancelled');
    $funding = l2Funding($dossier, ['funder_organisation_id' => $c->buyer_organisation_id]);
    app(FundingLinks::class)->attach($lot, $funding->id, admin());

    expect(PlaceCounts::forLots([$lot->id])[$lot->id])->toBe(['bought' => 10, 'entered' => 3, 'abandoned' => 1, 'waitlisted' => 1, 'remaining' => 7]);
});

it('ignores a funding refused after its link', function () {
    $c = mkCommitment();
    $lot = mkLot($c, 10);
    $dossier = l2Dossier();
    l2Enrol($dossier, l2Session(), mkTrainee('A'));
    $funding = l2Funding($dossier, ['funder_organisation_id' => $c->buyer_organisation_id]);
    app(FundingLinks::class)->attach($lot, $funding->id, admin());
    DB::table('fundings')->where('id', $funding->id)->update(['status' => 'refused']);

    expect(PlaceCounts::forLots([$lot->id])[$lot->id]['entered'])->toBe(0);
});

it('counts every enrolment of a dossier-wide funding once', function () {
    $c = mkCommitment();
    $lot = mkLot($c, 10);
    $dossier = l2Dossier();
    l2Enrol($dossier, l2Session(), mkTrainee('A'));
    l2Enrol($dossier, l2Session(null, ['starts_on' => '2027-01-04', 'ends_on' => '2027-01-08']), mkTrainee('B'));
    app(FundingLinks::class)->attach($lot, l2Funding($dossier, ['funder_organisation_id' => $c->buyer_organisation_id])->id, admin());

    expect(PlaceCounts::forLots([$lot->id])[$lot->id]['entered'])->toBe(2);
});

it('counts an enrolment covered twice in the same lot once', function () {
    $c = mkCommitment();
    $lot = mkLot($c, 10);
    $dossier = l2Dossier();
    $a = l2Enrol($dossier, l2Session(), mkTrainee('A'));
    app(FundingLinks::class)->attach($lot, l2Funding($dossier, ['funder_organisation_id' => $c->buyer_organisation_id, 'enrolment_id' => $a->id, 'amount' => '300,00'])->id, admin());
    app(FundingLinks::class)->attach($lot, l2Funding($dossier, ['funder_organisation_id' => $c->buyer_organisation_id])->id, admin());

    expect(PlaceCounts::forLots([$lot->id])[$lot->id]['entered'])->toBe(1);
});

it('counts only the trainees the market funds in a mixed session, and reports the others', function () {
    $c = mkCommitment();
    $lot = mkLot($c, 10);
    $session = l2Session();
    app(SessionLinks::class)->attach($lot, $session->id, admin());
    $region = l2Dossier();
    l2Enrol($region, $session, mkTrainee('Région'));
    app(FundingLinks::class)->attach($lot, l2Funding($region, ['funder_organisation_id' => $c->buyer_organisation_id])->id, admin());
    $opco = l2Dossier();
    l2Enrol($opco, $session, mkTrainee('Opco1'));
    l2Enrol($opco, $session, mkTrainee('Opco2'));
    l2Funding($opco);

    expect(PlaceCounts::forLots([$lot->id])[$lot->id]['entered'])->toBe(1)
        ->and(PlaceCounts::unfundedInSessions([$lot->id]))->toBe([$lot->id => [$session->id => 2]]);
});

it('goes negative on an overrun', function () {
    $c = mkCommitment();
    $lot = mkLot($c, 1);
    $dossier = l2Dossier();
    $session = l2Session();
    l2Enrol($dossier, $session, mkTrainee('A'));
    l2Enrol($dossier, $session, mkTrainee('B'));
    app(FundingLinks::class)->attach($lot, l2Funding($dossier, ['funder_organisation_id' => $c->buyer_organisation_id])->id, admin());

    expect(PlaceCounts::forLots([$lot->id])[$lot->id]['remaining'])->toBe(-1);
});

it('sums the lots of a commitment, remaining null when a lot has no places', function () {
    $c = mkCommitment();
    mkLot($c, 10);
    $capped = mkCommitment(['reference' => 'B']);
    mkLot($capped, 4);
    app(CommitmentWriter::class)->saveLot($capped, ['number' => '2', 'title' => 'Lot 2', 'places' => 6, 'unit_price' => null, 'pricing_unit_id' => null, 'hours' => null, 'training_ids' => []], admin());
    app(CommitmentWriter::class)->saveLot($c, ['number' => '2', 'title' => 'Lot 2', 'places' => null, 'unit_price' => null, 'pricing_unit_id' => null, 'hours' => null, 'training_ids' => []], admin());

    $counts = PlaceCounts::forCommitments([$c->id, $capped->id]);
    expect($counts[$c->id])->toBe(['bought' => 10, 'entered' => 0, 'abandoned' => 0, 'waitlisted' => 0, 'remaining' => null])
        ->and($counts[$capped->id])->toBe(['bought' => 10, 'entered' => 0, 'abandoned' => 0, 'waitlisted' => 0, 'remaining' => 10]);
});

it('counts the places of many lots in bounded queries', function () {
    $c = mkCommitment();
    $lots = collect(range(1, 20))->map(fn ($i) => app(CommitmentWriter::class)->saveLot($c, ['number' => "L{$i}", 'title' => "Lot {$i}", 'places' => 5, 'unit_price' => null, 'pricing_unit_id' => null, 'hours' => null, 'training_ids' => []], admin()));
    $dossier = l2Dossier();
    $session = l2Session(null, ['capacity' => 30]);
    foreach ($lots as $i => $lot) {
        $e = l2Enrol($dossier, $session, mkTrainee("T{$i}"));
        app(FundingLinks::class)->attach($lot, l2Funding($dossier, ['funder_organisation_id' => $c->buyer_organisation_id, 'enrolment_id' => $e->id])->id, admin());
    }

    DB::enableQueryLog();
    PlaceCounts::forLots($lots->pluck('id')->all());
    $queries = count(DB::getQueryLog());
    DB::disableQueryLog();

    // + 1: the « session » lots among them (spec 2026-12-15), still fixed.
    expect($queries)->toBeLessThanOrEqual(5);
});

it('stops counting a funding whose funder is no longer the buyer', function () {
    $c = mkCommitment();
    $lot = mkLot($c, 10);
    $session = l2Session();
    app(SessionLinks::class)->attach($lot, $session->id, admin());
    $dossier = l2Dossier();
    l2Enrol($dossier, $session, mkTrainee('A'));
    $funding = l2Funding($dossier, ['funder_organisation_id' => $c->buyer_organisation_id]);
    app(FundingLinks::class)->attach($lot, $funding->id, admin());
    DB::table('fundings')->where('id', $funding->id)->update(['funder_organisation_id' => mkBuyer('OPCO Mobilités')]);

    expect(PlaceCounts::forLots([$lot->id])[$lot->id]['entered'])->toBe(0)
        ->and(PlaceCounts::unfundedInSessions([$lot->id]))->toBe([$lot->id => [$session->id => 1]]);
});
