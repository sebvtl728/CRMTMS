<?php

use App\Modules\Catalogue\CatalogueServiceProvider;
use App\Modules\Catalogue\Training;
use App\Modules\Catalogue\Trainings;
use App\Modules\Core\References\CapFormationReferenceSeeder;
use App\Modules\Core\References\ReferenceList;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    CatalogueServiceProvider::registerReferenceUsage();
    CapFormationReferenceSeeder::run(tenant());
});

it('asks for a positioning test by default, untick saved, read back by the form and by Trainings', function () {
    $this->actingAs(admin(twoFactor: true));
    $das = crmItem(ReferenceList::Das, 'Hôtellerie-restauration')->id;

    $this->post('/catalogue/create', ['title' => 'Avec test', 'das_id' => $das])->assertRedirect('/catalogue');
    $with = Training::query()->sole();
    expect($with->positioning_test)->toBeTrue()
        ->and(app(Trainings::class)->find($with->id)?->positioningTest)->toBeTrue();

    $this->put("/catalogue/{$with->id}/edit", ['title' => 'Avec test', 'das_id' => $das, 'positioning_test' => false])->assertRedirect();
    expect($with->fresh()->positioning_test)->toBeFalse()
        ->and(app(Trainings::class)->find($with->id)?->positioningTest)->toBeFalse()
        ->and(app(Trainings::class)->withoutPositioningTest()->pluck('id')->all())->toBe([$with->id]);

    $this->get("/catalogue/{$with->id}/edit")->assertInertia(fn (Assert $p) => $p->where('training.positioning_test', false));

    $this->post('/catalogue/create', ['title' => 'X', 'das_id' => $das, 'positioning_test' => 'peut-être'])
        ->assertSessionHasErrors('positioning_test');
});
