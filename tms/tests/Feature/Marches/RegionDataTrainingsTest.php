<?php

use App\Modules\Catalogue\Trainings;
use App\Modules\Marches\Commitments\PublicCommitment;
use Carbon\CarbonImmutable;

require_once __DIR__.'/Support/marches.php';

beforeEach(function () {
    mkSetUp();
    $this->travelTo(CarbonImmutable::parse('2027-03-01 10:00', 'Europe/Paris'));
});

it('asks the Région data for a training of a live lot of a Région commitment only', function () {
    $covered = l2Training('Cuisine');
    $plain = l2Training('Service en salle');
    $trainings = app(Trainings::class);

    // A commitment without Région export asks nothing.
    $c = mkCommitment();
    mkLot($c, 12, [$covered->id]);
    expect($trainings->asksRegionData([$covered->id]))->toBeFalse();

    PublicCommitment::query()->whereKey($c->id)->update(['region_export' => true]);
    expect($trainings->asksRegionData([$covered->id]))->toBeTrue()
        ->and($trainings->asksRegionData([$plain->id]))->toBeFalse()
        ->and($trainings->asksRegionData([$plain->id, $covered->id]))->toBeTrue();

    // Ended: no longer.
    $this->travelTo(CarbonImmutable::parse('2028-01-01 10:00', 'Europe/Paris'));
    expect($trainings->asksRegionData([$covered->id]))->toBeFalse();
});

it('asks for every training under a live Région lot covering none in particular, and a ticked training always', function () {
    $plain = l2Training('Service en salle');
    $trainings = app(Trainings::class);
    $plain->update(['asks_region_data' => true]);
    expect($trainings->asksRegionData([$plain->id]))->toBeTrue();
    $plain->update(['asks_region_data' => false]);
    expect($trainings->asksRegionData([$plain->id]))->toBeFalse();

    $c = mkCommitment(['region_export' => true]);
    mkLot($c, 12, []);
    expect($trainings->asksRegionData([$plain->id]))->toBeTrue();

    $c->delete();
    expect($trainings->asksRegionData([$plain->id]))->toBeFalse();
});
