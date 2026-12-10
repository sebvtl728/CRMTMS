<?php

use App\Modules\Admissions\Candidatures\CandidatureStatus;
use App\Modules\Admissions\Candidatures\CandidatureTransitions;
use App\Modules\Core\References\ReferenceList;

require_once __DIR__.'/Support/admissions.php';

beforeEach(fn () => adSetUp());

it('moves the candidature to the interview when the received test is saved', function () {
    $c = adCandidature(['positioning_received_on' => null]);
    expect($c->status)->toBe(CandidatureStatus::Identified);

    $this->actingAs(admin(twoFactor: true))->put("/admissions/candidatures/{$c->id}", [
        'positioning_sent_on' => '2026-11-10', 'positioning_received_on' => '2026-11-18', 'positioning_result' => 'B1', 'to_interview' => true,
    ])->assertRedirect()->assertSessionHasNoErrors()->assertSessionHas('status', 'Test enregistré : la candidature passe à l\'étape « Entretien ».');

    expect($c->fresh()->status)->toBe(CandidatureStatus::Interview)
        ->and($c->fresh()->positioning_result)->toBe('B1');
});

it('refuses to move on without the reception date, and saves nothing', function () {
    $c = adCandidature(['positioning_received_on' => null]);

    $this->actingAs(admin(twoFactor: true))->put("/admissions/candidatures/{$c->id}", ['positioning_result' => 'B1', 'to_interview' => true])
        ->assertSessionHasErrors(['positioning_received_on' => 'Indiquez la date de réception du test.']);

    expect($c->fresh()->status)->toBe(CandidatureStatus::Identified)
        ->and($c->fresh()->positioning_result)->toBeNull();
});

it('never moves a candidature already at the interview or further, nor one out of the path', function () {
    $admin = admin(twoFactor: true);
    $admitted = adCandidature();
    app(CandidatureTransitions::class)->move($admitted, CandidatureStatus::Admitted, $admin);
    $rejected = adCandidature(['person_id' => adPerson('Martin')->id]);
    app(CandidatureTransitions::class)->move($rejected, CandidatureStatus::Rejected, $admin, crmItem(ReferenceList::CandidatureRefusalReason, 'Autre')->id);

    foreach ([$admitted, $rejected] as $c) {
        $this->actingAs($admin)->put("/admissions/candidatures/{$c->id}", ['positioning_received_on' => '2026-11-18', 'to_interview' => true])
            ->assertRedirect()->assertSessionHasNoErrors();
    }
    expect($admitted->fresh()->status)->toBe(CandidatureStatus::Admitted)
        ->and($rejected->fresh()->status)->toBe(CandidatureStatus::Rejected);
});

it('moves the candidature to the interview when the interview card is saved with its content', function () {
    $c = adCandidature();
    expect($c->status)->toBe(CandidatureStatus::Identified);

    $this->actingAs(admin(twoFactor: true))->put("/admissions/candidatures/{$c->id}", ['interview_at' => '2026-11-20T14:00', 'interview_card' => true])
        ->assertRedirect()->assertSessionHasNoErrors();

    expect($c->fresh()->status)->toBe(CandidatureStatus::Interview);
});

it('keeps the stage when the interview card is saved empty, or for a candidature already admitted', function () {
    $admin = admin(twoFactor: true);
    $empty = adCandidature();
    $admitted = adCandidature(['person_id' => adPerson('Martin')->id]);
    app(CandidatureTransitions::class)->move($admitted, CandidatureStatus::Admitted, $admin);

    $this->actingAs($admin)->put("/admissions/candidatures/{$empty->id}", ['interview_card' => true])->assertSessionHasNoErrors();
    $this->actingAs($admin)->put("/admissions/candidatures/{$admitted->id}", ['interview_at' => '2026-11-20T14:00', 'interview_card' => true])->assertSessionHasNoErrors();

    expect($empty->fresh()->status)->toBe(CandidatureStatus::Identified)
        ->and($admitted->fresh()->status)->toBe(CandidatureStatus::Admitted);
});
