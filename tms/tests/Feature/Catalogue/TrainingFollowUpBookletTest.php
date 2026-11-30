<?php

use App\Modules\Catalogue\CatalogueServiceProvider;
use App\Modules\Catalogue\Training;
use App\Modules\Catalogue\Trainings;
use App\Modules\Core\Audit\AuditLog;
use App\Modules\Core\References\CapFormationReferenceSeeder;
use App\Modules\Core\References\ReferenceList;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    CatalogueServiceProvider::registerReferenceUsage();
    CapFormationReferenceSeeder::run(tenant());
});

it('is off by default, saved when ticked, read back by the form and by Trainings, and journalled', function () {
    $this->actingAs(admin(twoFactor: true));
    $das = crmItem(ReferenceList::Das, 'Hôtellerie-restauration')->id;

    $this->post('/catalogue/create', ['title' => 'Sans livret', 'das_id' => $das])->assertRedirect('/catalogue');
    $plain = Training::query()->sole();
    expect($plain->follow_up_booklet)->toBeFalse()
        ->and(app(Trainings::class)->find($plain->id)?->followUpBooklet)->toBeFalse();

    $this->post('/catalogue/create', ['title' => 'Avec livret', 'das_id' => $das, 'follow_up_booklet' => true])->assertRedirect('/catalogue');
    $training = Training::query()->where('title', 'Avec livret')->sole();
    expect($training->follow_up_booklet)->toBeTrue()
        ->and(app(Trainings::class)->find($training->id)?->followUpBooklet)->toBeTrue();

    $this->get("/catalogue/{$training->id}/edit")->assertInertia(fn (Assert $p) => $p->where('training.follow_up_booklet', true));

    $this->put("/catalogue/{$plain->id}/edit", ['title' => 'Sans livret', 'das_id' => $das, 'follow_up_booklet' => true])->assertRedirect();
    expect($plain->fresh()->follow_up_booklet)->toBeTrue()
        ->and(AuditLog::query()->where('auditable_id', $plain->id)->latest('created_at')->first()?->new_values)
        ->toMatchArray(['follow_up_booklet' => true]);

    $this->post('/catalogue/create', ['title' => 'X', 'das_id' => $das, 'follow_up_booklet' => 'peut-être'])
        ->assertSessionHasErrors('follow_up_booklet');
});
