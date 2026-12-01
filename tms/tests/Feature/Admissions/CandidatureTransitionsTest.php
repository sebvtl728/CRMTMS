<?php

use App\Modules\Admissions\Candidatures\CandidatureStatus;
use App\Modules\Admissions\Candidatures\CandidatureTransitions;
use App\Modules\Admissions\Candidatures\CandidatureWriter;
use App\Modules\Core\Audit\AuditLog;
use App\Modules\Core\References\ReferenceList;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

require_once __DIR__.'/Support/admissions.php';

beforeEach(fn () => adSetUp());

it('moves forward one stage or more', function () {
    $c = adCandidature();
    app(CandidatureTransitions::class)->move($c, CandidatureStatus::PositioningSent, admin());
    expect($c->fresh()->status)->toBe(CandidatureStatus::PositioningSent);

    app(CandidatureTransitions::class)->move($c->fresh(), CandidatureStatus::Admitted, admin());
    expect($c->fresh()->status)->toBe(CandidatureStatus::Admitted);
});

it('admits only a candidate with a training', function () {
    $c = app(CandidatureWriter::class)->create(['person_id' => adPerson()->id, 'das_id' => crmItem(ReferenceList::Das, 'Métiers supports')->id], admin());

    try {
        app(CandidatureTransitions::class)->move($c, CandidatureStatus::Admitted, admin());
        $this->fail('expected a validation error');
    } catch (ValidationException $e) {
        expect($e->errors()['training_id'][0])->toBe('Choisissez la formation visée avant d\'admettre le candidat.');
    }
});

it('needs a reason to reject, and keeps it', function () {
    $c = adCandidature();
    try {
        app(CandidatureTransitions::class)->move($c, CandidatureStatus::Rejected, admin());
        $this->fail('expected a validation error');
    } catch (ValidationException $e) {
        expect($e->errors()['decision_reason_id'][0])->toBe('Indiquez le motif.');
    }

    $reason = crmItem(ReferenceList::CandidatureRefusalReason, 'Niveau insuffisant');
    app(CandidatureTransitions::class)->move($c, CandidatureStatus::Rejected, admin(), $reason->id);
    expect($c->fresh()->status)->toBe(CandidatureStatus::Rejected)
        ->and($c->fresh()->decision_reason_id)->toBe($reason->id);

    // Back on the path: the reason goes.
    app(CandidatureTransitions::class)->move($c->fresh(), CandidatureStatus::Interview, admin());
    expect($c->fresh()->decision_reason_id)->toBeNull();
});

it('goes back on the path while no dossier exists', function () {
    $c = adCandidature();
    app(CandidatureTransitions::class)->move($c, CandidatureStatus::Admitted, admin());
    app(CandidatureTransitions::class)->move($c->fresh(), CandidatureStatus::Interview, admin());

    expect($c->fresh()->status)->toBe(CandidatureStatus::Interview);
});

it('refuses to withdraw an admitted candidate or to stay on the same stage', function () {
    $c = adCandidature();
    expect(fn () => app(CandidatureTransitions::class)->move($c, CandidatureStatus::Identified, admin()))->toThrow(HttpException::class);

    app(CandidatureTransitions::class)->move($c, CandidatureStatus::Admitted, admin());
    expect(fn () => app(CandidatureTransitions::class)->move($c->fresh(), CandidatureStatus::Withdrawn, admin()))->toThrow(HttpException::class);
});

it('journals the change of stage and moves through the route', function () {
    $c = adCandidature();
    $this->actingAs(chargeRelations())->post("/admissions/candidatures/{$c->id}/status", ['status' => 'positioning_sent'])->assertRedirect();

    expect($c->fresh()->status)->toBe(CandidatureStatus::PositioningSent)
        ->and(AuditLog::query()->where('auditable_id', $c->id)->where('event', 'updated')->latest('id')->first()?->new_values['status'] ?? null)->toBe('positioning_sent');

    $this->post("/admissions/candidatures/{$c->id}/status", ['status' => 'nope'])->assertSessionHasErrors('status');
});

it('requires the positioning test back before the interview or the admission', function () {
    $c = adCandidature(['positioning_received_on' => null]);
    foreach ([CandidatureStatus::Interview, CandidatureStatus::Admitted] as $to) {
        try {
            app(CandidatureTransitions::class)->move($c->fresh(), $to, admin());
            $this->fail('expected a validation error');
        } catch (ValidationException $e) {
            expect($e->errors()['positioning_received_on'][0])->toBe('Le test de positionnement est obligatoire : indiquez sa date de réception avant l\'entretien.');
        }
    }
    // Sent is fine; once received, the interview opens.
    app(CandidatureTransitions::class)->move($c->fresh(), CandidatureStatus::PositioningSent, admin());
    app(CandidatureWriter::class)->update($c->fresh(), ['positioning_received_on' => '2026-11-18'], admin());
    app(CandidatureTransitions::class)->move($c->fresh(), CandidatureStatus::Interview, admin());
    expect($c->fresh()->status)->toBe(CandidatureStatus::Interview);
});
