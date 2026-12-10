<?php

use App\Modules\Admissions\Candidatures\CandidatureStatus;
use App\Modules\Admissions\Candidatures\CandidatureTransitions;
use App\Modules\Admissions\Positioning\PositioningSending;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;

require_once __DIR__.'/Support/admissions.php';
require_once __DIR__.'/Support/positioning.php';

beforeEach(function () {
    adSetUp();
    fakeImportDisk();
    Queue::fake();
});

it('refuses to send the positioning test while the pathway is undecided', function () {
    [$c, $test] = posCandidature();
    $c->update(['pathway' => null]);

    $this->actingAs(admin(twoFactor: true));
    posSend($c, $test)->assertSessionHasErrors(['pathway' => 'Choisissez d\'abord le parcours (carte Orientation) : sans lui, le candidat ne peut pas passer à l\'étape test.']);

    expect(PositioningSending::query()->count())->toBe(0)
        ->and($c->fresh()->status)->toBe(CandidatureStatus::Identified);
});

it('refuses to move to a test stage while the pathway is undecided', function () {
    $c = adCandidature(['positioning_received_on' => null]);
    $c->update(['pathway' => null]);

    expect(fn () => app(CandidatureTransitions::class)->move($c, CandidatureStatus::PositioningSent, admin()))
        ->toThrow(ValidationException::class);
    expect($c->fresh()->status)->toBe(CandidatureStatus::Identified);
});

it('sends the test once the pathway is chosen', function () {
    [$c, $test] = posCandidature();
    $c->update(['pathway' => 'trainee']);

    $this->actingAs(admin(twoFactor: true));
    posSend($c, $test)->assertSessionHasNoErrors();

    expect($c->fresh()->status)->toBe(CandidatureStatus::PositioningSent);
});
