<?php

use App\Modules\Sessions\Planning\Seance;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/Support/lot2a.php';
require_once __DIR__.'/Support/planning.php';

beforeEach(function () {
    plSetUp();
});

it('lists on the session card the trainers of its séances, each once, by name', function () {
    $session = plSession();
    $module = plModule($session);
    $martin = plTrainer('Martin');
    $bernard = plTrainer('Bernard');
    $absent = plTrainer('Zola');
    plSeance($module, '2026-09-02', extra: ['trainer_id' => $martin->id]);
    plSeance($module, '2026-09-03', extra: ['trainer_id' => $martin->id]);
    plSeance($module, '2026-09-04', extra: ['trainer_id' => $bernard->id]);
    plSeance($module, '2026-09-05'); // no trainer yet
    // A cancelled séance does not make its trainer one of the session.
    plSeance($module, '2026-09-08', extra: ['trainer_id' => $absent->id])->forceFill(['status' => Seance::CANCELLED])->save();

    $this->actingAs(plManager())->get('/sessions/'.$session->id)
        ->assertInertia(fn (Assert $p) => $p->where('session.trainers', ['Paul Bernard', 'Paul Martin']));
});

it('lists no trainer before the planning has one', function () {
    $session = plSession();

    $this->actingAs(plManager())->get('/sessions/'.$session->id)
        ->assertInertia(fn (Assert $p) => $p->where('session.trainers', []));
});
