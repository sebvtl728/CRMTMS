<?php

use App\Modules\Catalogue\TrainingModules;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/Support/admissions.php';

beforeEach(function () {
    adSetUp();
});

it('records the modules a candidate is exempted from, only modules of the training', function () {
    $training = adTraining();
    TrainingModules::sync($training, [
        ['title' => 'Mise en place', 'duration_hours' => '50'],
        ['title' => 'Dressage', 'duration_hours' => '42'],
    ]);
    $c = adCandidature(['training_id' => $training->id]);
    [$first, $second] = $training->modules()->orderBy('position')->pluck('id')->all();

    $this->actingAs(admin(twoFactor: true));
    $this->put("/admissions/candidatures/{$c->id}/dispenses", ['module_ids' => [$second]])->assertRedirect();
    expect($c->fresh()->dispensed_module_ids)->toBe([$second]);

    $this->get("/admissions/candidatures/{$c->id}")->assertInertia(fn (Assert $p) => $p
        ->where('candidature.booklet.modules', [
            ['id' => $first, 'title' => 'Mise en place', 'duration_hours' => '50.00', 'dispensed' => false],
            ['id' => $second, 'title' => 'Dressage', 'duration_hours' => '42.00', 'dispensed' => true],
        ]));

    $this->put("/admissions/candidatures/{$c->id}/dispenses", ['module_ids' => [(string) Str::uuid7()]])
        ->assertSessionHasErrors('module_ids');
    $this->actingAs(adUser(['admissions.candidatures.view' => null]))
        ->put("/admissions/candidatures/{$c->id}/dispenses", ['module_ids' => []])->assertForbidden();
});
