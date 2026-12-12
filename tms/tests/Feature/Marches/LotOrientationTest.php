<?php

use App\Modules\Core\References\ReferenceList;
use App\Modules\Marches\Orientation\LotOrientation;
use App\Modules\Sessions\Enrolments\Enrolment;
use App\Modules\Sessions\Enrolments\Enrolments;
use App\Modules\Sessions\Public\Prescriptions;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/Support/marches.php';

beforeEach(function () {
    mkSetUp();
    $this->travelTo(CarbonImmutable::parse('2026-12-12 10:00', 'Europe/Paris'));
});

/** Gives each enrolment the prescription of its prescriber label (fake Admissions). */
function loPrescribe(array $byEnrolment): void
{
    $enrolments = Enrolment::query()->whereIn('id', array_keys($byEnrolment))->get(['id', 'dossier_id', 'person_id']);
    $byDossier = [];
    foreach ($enrolments as $e) {
        [$id, $label] = $byEnrolment[$e->id];
        $byDossier[$e->dossier_id] = ['person_id' => $e->person_id, 'prescriber_id' => $id, 'prescriber_label' => $label, 'number' => null, 'prescribed_on' => null];
    }
    Prescriptions::register(fn (array $dossierIds): array => array_intersect_key($byDossier, array_flip($dossierIds)));
}

it('counts the oriented, entered and exited trainees of a lot per prescriber, and its exits per situation', function () {
    $c = mkCommitment();
    $lot = mkLot($c, 10);
    $session = l2Session(null, ['starts_on' => '2026-11-16', 'ends_on' => '2027-01-29', 'planned_hours' => '35']);
    [$lea] = cnFunded($c, $lot, $session, ['Durand']);
    [$tom] = cnFunded($c, $lot, $session, ['Petit']);
    [$ana] = cnFunded($c, $lot, $session, ['Martin']);
    [$wait] = cnFunded($c, $lot, $session, ['Attente']);
    Enrolment::query()->whereKey($wait->id)->update(['status' => 'waitlisted', 'waitlist_position' => 1]);
    loPrescribe([$lea->id => ['ft', 'France Travail Nantes'], $tom->id => ['ft', 'France Travail Nantes'], $wait->id => ['ml', 'Mission locale']]);
    app(Enrolments::class)->leave($lea->fresh(), CarbonImmutable::parse('2026-11-30'));
    app(Enrolments::class)->recordSituations($lea->fresh(), ['exit_situation_id' => crmItem(ReferenceList::ExitSituation, 'Emploi')->id]);

    expect(LotOrientation::forLots([$lot->id])[$lot->id])->toBe([
        'prescribers' => [
            ['id' => 'ft', 'label' => 'France Travail Nantes', 'oriented' => 2, 'entered' => 2, 'exited' => 1],
            ['id' => null, 'label' => 'Sans prescription', 'oriented' => 1, 'entered' => 1, 'exited' => 0],
        ],
        'exits' => [
            'at_exit' => ['employment' => 1, 'training' => 0, 'seeking' => 0, 'other' => 0, 'none' => 0],
            'at_six_months' => ['employment' => 0, 'training' => 0, 'seeking' => 0, 'other' => 0, 'none' => 0],
        ],
    ]);
});

it('reads the orientation of any number of lots in a fixed number of queries', function () {
    $c = mkCommitment();
    $session = l2Session(null, ['starts_on' => '2026-11-16', 'ends_on' => '2027-01-29', 'planned_hours' => '35']);
    $lots = collect(range(1, 4))->map(function () use ($c, $session) {
        $lot = mkLot($c, 10);
        cnFunded($c, $lot, $session, ['A', 'B']);

        return $lot;
    });
    loPrescribe([]);
    $count = function (array $ids): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        LotOrientation::forLots($ids);

        return count(DB::getQueryLog());
    };

    expect($count([$lots[0]->id]))->toBe($count($lots->pluck('id')->all()));
    expect(LotOrientation::forLots([]))->toBe([]);
});

it('shows the prescribers of each lot on the commitment page', function () {
    $c = mkCommitment();
    $lot = mkLot($c, 10);
    cnFunded($c, $lot, l2Session(null, ['starts_on' => '2026-11-16', 'ends_on' => '2027-01-29', 'planned_hours' => '35']), ['Durand']);

    $this->actingAs(admin(twoFactor: true))->get("/marches/{$c->id}")->assertInertia(fn ($p) => $p
        ->where('lots.0.orientation.prescribers.0', ['id' => null, 'label' => 'Sans prescription', 'oriented' => 1, 'entered' => 1, 'exited' => 0]));
});
