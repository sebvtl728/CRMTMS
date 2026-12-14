<?php

use App\Modules\Catalogue\CatalogueServiceProvider;
use App\Modules\Catalogue\RegionDataTrainings;
use App\Modules\Catalogue\Training;
use App\Modules\Catalogue\Trainings;
use App\Modules\Core\References\CapFormationReferenceSeeder;
use App\Modules\Core\References\ReferenceList;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    CatalogueServiceProvider::registerReferenceUsage();
    CapFormationReferenceSeeder::run(tenant());
    RegionDataTrainings::flush();
});

it('saves the « renseignements Région » box, off by default, read back by the form', function () {
    $this->actingAs(admin(twoFactor: true));
    $das = crmItem(ReferenceList::Das, 'Hôtellerie-restauration')->id;

    $this->post('/catalogue/create', ['title' => 'Cuisine', 'das_id' => $das])->assertRedirect('/catalogue');
    $training = Training::query()->sole();
    expect($training->asks_region_data)->toBeFalse();

    $this->put("/catalogue/{$training->id}/edit", ['title' => 'Cuisine', 'das_id' => $das, 'asks_region_data' => true])->assertRedirect();
    expect($training->fresh()->asks_region_data)->toBeTrue();
    $this->get("/catalogue/{$training->id}/edit")->assertInertia(fn (Assert $p) => $p->where('training.asks_region_data', true));

    $this->post('/catalogue/create', ['title' => 'X', 'das_id' => $das, 'asks_region_data' => 'peut-être'])
        ->assertSessionHasErrors('asks_region_data');
});

it('asks the Région data for a ticked training or one a module declares', function () {
    $das = crmItem(ReferenceList::Das, 'Hôtellerie-restauration')->id;
    $plain = Training::query()->create(['title' => 'Simple', 'das_id' => $das]);
    $ticked = Training::query()->create(['title' => 'Cochée', 'das_id' => $das, 'asks_region_data' => true]);
    $declared = Training::query()->create(['title' => 'Déclarée', 'das_id' => $das]);
    $trainings = app(Trainings::class);

    expect($trainings->asksRegionData([$plain->id]))->toBeFalse()
        ->and($trainings->asksRegionData([$plain->id, $ticked->id]))->toBeTrue()
        ->and($trainings->asksRegionData([]))->toBeFalse();

    RegionDataTrainings::register('test', fn (): array => [$declared->id]);
    expect($trainings->asksRegionData([$declared->id]))->toBeTrue()
        ->and($trainings->asksRegionData([$plain->id]))->toBeFalse();

    RegionDataTrainings::register('test.all', fn (): string => RegionDataTrainings::ALL);
    expect($trainings->asksRegionData([$plain->id]))->toBeTrue();
});
