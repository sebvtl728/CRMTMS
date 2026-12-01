<?php

use App\Modules\Admissions\Candidatures\Candidature;
use App\Modules\Admissions\Candidatures\CandidatureStatus;
use App\Modules\Admissions\Candidatures\CandidatureTransitions;
use App\Modules\Admissions\Candidatures\CandidatureWriter;
use App\Modules\Admissions\Candidatures\PositioningRequirement;
use App\Modules\Catalogue\Trainings;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Qualite\Public\Measures;
use Illuminate\Validation\ValidationException;

require_once __DIR__.'/Support/admissions.php';

beforeEach(fn () => adSetUp());

it('asks for the test by default, as before', function () {
    $c = adCandidature(['positioning_received_on' => null]);

    expect(adTraining()->positioning_test)->toBeTrue()
        ->and(app(Trainings::class)->find(adTraining()->id)?->positioningTest)->toBeTrue()
        ->and(PositioningRequirement::for($c))->toBeTrue();
});

it('follows a training without test: the interview and the admission open without it', function () {
    adTraining()->forceFill(['positioning_test' => false])->save();
    $c = adCandidature(['positioning_received_on' => null]);

    expect(PositioningRequirement::for($c))->toBeFalse();
    app(CandidatureTransitions::class)->move($c, CandidatureStatus::Interview, admin());
    app(CandidatureTransitions::class)->move($c->fresh(), CandidatureStatus::Admitted, admin());
    expect($c->fresh()->status)->toBe(CandidatureStatus::Admitted);
});

it('asks for the test while no training is chosen', function () {
    $c = adCandidature(['training_id' => null, 'das_id' => crmItem(ReferenceList::Das, 'Hôtellerie-restauration')->id]);

    expect(PositioningRequirement::for($c))->toBeTrue();
});

it('lets one candidature skip the test, or require it against its training', function () {
    $c = adCandidature(['positioning_received_on' => null]);
    app(CandidatureWriter::class)->update($c, ['positioning_required' => false], admin());
    expect($c->fresh()->positioning_required)->toBeFalse()
        ->and(PositioningRequirement::for($c->fresh()))->toBeFalse();
    app(CandidatureTransitions::class)->move($c->fresh(), CandidatureStatus::Interview, admin());

    adTraining()->forceFill(['positioning_test' => false])->save();
    $other = adCandidature(['person_id' => adPerson('Martin')->id, 'positioning_received_on' => null, 'positioning_required' => true]);
    expect(PositioningRequirement::for($other))->toBeTrue()
        ->and(fn () => app(CandidatureTransitions::class)->move($other, CandidatureStatus::Interview, admin()))->toThrow(ValidationException::class);

    // Back to the training's choice.
    app(CandidatureWriter::class)->update($other->fresh(), ['positioning_required' => null], admin());
    expect($other->fresh()->positioning_required)->toBeNull()
        ->and(PositioningRequirement::for($other->fresh()))->toBeFalse();
});

it('keeps the dates of a test already sent when the test is no longer asked', function () {
    $c = adCandidature(['positioning_sent_on' => '2026-11-01', 'positioning_received_on' => null]);
    app(CandidatureTransitions::class)->move($c, CandidatureStatus::PositioningSent, admin());
    app(CandidatureWriter::class)->update($c->fresh(), ['positioning_required' => false], admin());

    $fresh = $c->fresh();
    expect($fresh->status)->toBe(CandidatureStatus::PositioningSent)
        ->and($fresh->positioning_sent_on?->toDateString())->toBe('2026-11-01');
});

it('filters in SQL the candidatures that ask for the test', function () {
    $asked = adCandidature();
    $skipped = adCandidature(['person_id' => adPerson('Martin')->id, 'positioning_required' => false]);
    adTraining('BTS MCO', null)->forceFill(['positioning_test' => false])->save();
    $noTest = adCandidature(['person_id' => adPerson('Petit')->id, 'training_id' => adTraining('BTS MCO', null)->id]);
    $forced = adCandidature(['person_id' => adPerson('Leroy')->id, 'training_id' => adTraining('BTS MCO', null)->id, 'positioning_required' => true]);

    $ids = PositioningRequirement::scope(Candidature::query())->pluck('id')->all();
    expect($ids)->toContain($asked->id, $forced->id)->not->toContain($skipped->id, $noTest->id);
});

it('counts only the candidatures that ask for the test (Qualiopi indicator 8)', function () {
    adCandidature();
    adCandidature(['person_id' => adPerson('Martin')->id, 'positioning_received_on' => null, 'positioning_required' => false]);

    $measure = collect(Measures::for(8))->firstWhere('key', 'admissions.positioning');
    expect($measure['value'])->toBe('1 / 1');
});

it('shows the switch on the candidature page', function () {
    $c = adCandidature(['positioning_required' => false]);

    $this->actingAs(admin(twoFactor: true))->get("/admissions/candidatures/{$c->id}")->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('candidature.positioning_required', false)
            ->where('candidature.positioning_override', false)
            ->where('candidature.training_positioning_test', true));
});
