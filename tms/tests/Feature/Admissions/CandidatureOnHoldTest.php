<?php

use App\Modules\Admissions\Candidatures\CandidatureListQuery;
use App\Modules\Admissions\Candidatures\CandidatureStatus;
use App\Modules\Admissions\Candidatures\CandidatureTransitions;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Core\Todo\TodoSources;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/Support/admissions.php';

beforeEach(function () {
    adSetUp();
    $this->travelTo(CarbonImmutable::parse('2026-11-20 10:00', 'Europe/Paris'));
});

it('puts a candidate on hold after the interview, then admits or rejects them', function () {
    $user = admin(twoFactor: true);
    $c = adCandidature();
    app(CandidatureTransitions::class)->move($c, CandidatureStatus::Interview, $user);

    $this->actingAs($user)->post("/admissions/candidatures/{$c->id}/status", ['status' => 'on_hold'])->assertRedirect()->assertSessionHasNoErrors();
    expect($c->fresh()->status)->toBe(CandidatureStatus::OnHold)
        ->and(CandidatureStatus::OnHold->label())->toBe('En attente');

    $this->post("/admissions/candidatures/{$c->id}/status", ['status' => 'admitted'])->assertSessionHasNoErrors();
    expect($c->fresh()->status)->toBe(CandidatureStatus::Admitted);

    $other = adCandidature();
    app(CandidatureTransitions::class)->move($other, CandidatureStatus::OnHold, $user);
    $reason = crmItem(ReferenceList::CandidatureRefusalReason, 'Niveau insuffisant');
    app(CandidatureTransitions::class)->move($other->fresh(), CandidatureStatus::Rejected, $user, $reason->id);
    expect($other->fresh()->status)->toBe(CandidatureStatus::Rejected);
});

it('shows since when the decision waits on the candidature page', function () {
    $user = admin(twoFactor: true);
    $c = adCandidature();
    app(CandidatureTransitions::class)->move($c, CandidatureStatus::Interview, $user);
    $this->travelTo(CarbonImmutable::parse('2026-11-24 15:00', 'Europe/Paris'));
    app(CandidatureTransitions::class)->move($c->fresh(), CandidatureStatus::OnHold, $user);
    $this->travelTo(CarbonImmutable::parse('2026-11-27 09:00', 'Europe/Paris'));

    $this->actingAs($user)->get("/admissions/candidatures/{$c->id}")
        ->assertInertia(fn (Assert $p) => $p->where('candidature.status', 'on_hold')->where('candidature.status_label', 'En attente')->where('candidature.on_hold_since', '2026-11-24'));

    app(CandidatureTransitions::class)->move($c->fresh(), CandidatureStatus::Admitted, $user);
    $this->get("/admissions/candidatures/{$c->id}")->assertInertia(fn (Assert $p) => $p->where('candidature.on_hold_since', null));
});

it('lists the candidatures on hold in « À traiter » and in the list filter', function () {
    $user = admin(twoFactor: true);
    $waiting = adCandidature();
    app(CandidatureTransitions::class)->move($waiting, CandidatureStatus::OnHold, $user);
    adCandidature();

    $row = collect(TodoSources::for($user))->firstWhere('key', 'admissions.on_hold');
    expect($row['count'])->toBe(1)
        ->and($row['url'])->toBe('/admissions/candidatures?etape=on_hold')
        ->and($row['label'])->toBe('Candidatures en attente de décision');

    $ids = CandidatureListQuery::build($user, CandidatureListQuery::filters(['etape' => 'on_hold']))->pluck('candidatures.id')->all();
    expect($ids)->toBe([$waiting->id]);
});
