<?php

use App\Modules\Admissions\Candidatures\CandidatureFile;
use App\Modules\Crm\Public\FicheLinks;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/Support/admissions.php';

beforeEach(function () {
    adSetUp();
    fakeImportDisk();
    config(['documents.gotenberg_url' => 'http://gotenberg:3000']);
    Http::fake(fn (Request $r) => Http::response('%PDF-1.7 entretien', 200, ['Content-Type' => 'application/pdf']));
});

it('shows each sensitive field with its own right only', function () {
    $c = adCandidature(['rqth' => true, 'adaptation_needs' => 'Pauses', 'interview_report' => 'Motivée'], admin(twoFactor: true));
    $this->actingAs(adUser(['admissions.candidatures.view' => null, 'admissions.rqth.view' => null]));

    $this->get("/admissions/candidatures/{$c->id}")->assertInertia(fn (Assert $p) => $p
        ->where('candidature.rqth', true)->missing('candidature.adaptation_needs')->missing('candidature.interview_report')
        ->where('can.rqth', true)->where('can.adaptation', false)->where('can.interview_report', false)->where('can.nir', false));
});

it('ignores a sensitive field written without its right', function () {
    $c = adCandidature(['adaptation_needs' => 'Pauses'], admin(twoFactor: true));
    $this->actingAs(adUser(['admissions.candidatures.view' => null, 'admissions.candidatures.update' => null, 'admissions.rqth.view' => null]));

    $this->put("/admissions/candidatures/{$c->id}", ['adaptation_needs' => 'Autre', 'rqth' => true])->assertSessionHasNoErrors();

    expect($c->fresh()->adaptation_needs)->toBe('Pauses')->and($c->fresh()->rqth)->toBeTrue();
});

it('serves the interview report PDF only with the report, RQTH and adaptation rights it prints', function () {
    $c = adCandidature();
    $this->actingAs(admin(twoFactor: true))->put("/admissions/candidatures/{$c->id}", ['interview_at' => '2026-11-20T14:00', 'interview_report' => 'Motivée', 'interview_pdf' => true]);
    $file = CandidatureFile::query()->where('kind', CandidatureFile::INTERVIEW)->sole();

    $this->actingAs(adUser(['admissions.candidatures.view' => null, 'admissions.rqth.view' => null]))
        ->get("/admissions/candidatures/{$c->id}/files/{$file->id}")->assertNotFound();
    $this->actingAs(adUser(['admissions.candidatures.view' => null, 'admissions.interview_report.view' => null]))
        ->get("/admissions/candidatures/{$c->id}/files/{$file->id}")->assertNotFound();
    $this->actingAs(adUser(['admissions.candidatures.view' => null, 'admissions.interview_report.view' => null, 'admissions.rqth.view' => null, 'admissions.adaptation.view' => null]))
        ->get("/admissions/candidatures/{$c->id}/files/{$file->id}")->assertOk();
});

it('requires the four sensitive rights for the GDPR export of candidatures', function () {
    expect(FicheLinks::exportPermissions())->toContain(
        'admissions.candidatures.view', 'admissions.sensitive.view', 'admissions.rqth.view', 'admissions.adaptation.view', 'admissions.interview_report.view',
    );
});
