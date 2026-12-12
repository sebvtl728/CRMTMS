<?php

use App\Modules\Core\References\ReferenceList;
use App\Modules\Marches\Reports\TraineeRows;
use App\Modules\Sessions\Enrolments\Enrolments;
use App\Modules\Sessions\Public\Prescriptions;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/Support/marches.php';

beforeEach(function () {
    mkSetUp();
    $this->travelTo(CarbonImmutable::parse('2026-12-12 10:00', 'Europe/Paris'));
});

it('lists one row per funded trainee of the commitment, with prescription, entry, exit, hours and situations', function () {
    $c = mkCommitment();
    $lot = mkLot($c, 12);
    [$session, $seances] = cnSession(['2026-09-02', '2026-09-03']);
    [$tom, $lea] = cnFunded($c, $lot, $session, ['Tom', 'Léa']);
    cnPresent($seances, $lea);
    cnPresent([$seances[0]], $tom);
    app(Enrolments::class)->abandon($tom->fresh(), CarbonImmutable::parse('2026-09-03'), crmItem(ReferenceList::AbandonReason, 'Maladie')->id);
    app(Enrolments::class)->recordSituations($lea->fresh(), ['exit_situation_id' => crmItem(ReferenceList::ExitSituation, 'Emploi')->id]);
    Prescriptions::register(fn (array $dossierIds): array => [$lea->dossier_id => [
        'person_id' => $lea->person_id, 'prescriber_id' => 'x', 'prescriber_label' => 'Mission locale', 'number' => 'P-12', 'prescribed_on' => '2026-08-20',
    ]]);

    $rows = TraineeRows::for($c->fresh());

    expect($rows)->toHaveCount(2)
        // Sorted by lot, session, then name.
        ->and(array_column($rows, 'last_name'))->toBe(['Léa', 'Tom'])
        ->and($rows[0])->toMatchArray([
            'lot' => '1', 'lot_title' => 'Lot unique', 'first_name' => 'Test', 'prescriber' => 'Mission locale', 'prescription_number' => 'P-12',
            'prescribed_on' => '2026-08-20', 'status' => 'Inscrit', 'agreed' => false, 'exit_on' => '2026-09-30', 'abandon_reason' => null,
            'realised_minutes' => 360, 'exit_situation' => 'Emploi', 'followup_situation' => null,
        ])
        ->and($rows[1])->toMatchArray([
            'prescriber' => 'Sans prescription', 'prescription_number' => null, 'status' => 'Abandon', 'exit_on' => '2026-09-03',
            'abandon_reason' => 'Maladie', 'realised_minutes' => 180,
        ])
        ->and($rows[0]['session_starts_on'])->toBe('2026-09-01');
});

it('writes no exit date before the trainee has left', function () {
    $c = mkCommitment();
    $lot = mkLot($c, 12);
    [$e] = cnFunded($c, $lot, l2Session(null, ['starts_on' => '2026-12-01', 'ends_on' => '2027-02-26', 'planned_hours' => '35']), ['Durand']);

    expect(TraineeRows::for($c->fresh())[0])->toMatchArray(['last_name' => 'Durand', 'exit_on' => null]);
});

it('lists the trainees in a fixed number of queries', function () {
    $c = mkCommitment();
    $lot = mkLot($c, 12);
    [$session] = cnSession();
    cnFunded($c, $lot, $session, ['Léa']);
    $count = function () use ($c): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        TraineeRows::for($c->fresh());

        return count(DB::getQueryLog());
    };
    $one = $count();
    [$other] = cnSession(['2026-09-10']);
    cnFunded($c, $lot, $other, ['Tom', 'Zoé']);
    expect($count())->toBe($one);
});

it('writes no exit date for a trainee who never entered, and sorts names whatever their case', function () {
    $c = mkCommitment();
    $lot = mkLot($c, 12);
    [$session] = cnSession();
    [$zola, $brito] = cnFunded($c, $lot, $session, ['Zola', 'de Brito']);
    DB::table('enrolments')->where('id', $zola->id)->update(['status' => 'waitlisted', 'waitlist_position' => 1, 'entered_on' => null]);

    $rows = TraineeRows::for($c->fresh());

    expect(array_column($rows, 'last_name'))->toBe(['de Brito', 'Zola'])
        ->and($rows[1])->toMatchArray(['status' => 'En attente', 'exit_on' => null])
        ->and($rows[0]['exit_on'])->toBe('2026-09-30');
});
