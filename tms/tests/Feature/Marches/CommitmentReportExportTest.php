<?php

use App\Modules\Core\Access\Role;
use App\Modules\Core\Audit\AuditLog;
use App\Modules\Core\Documents\PdfRenderer;
use App\Modules\Marches\Http\CommitmentReportController;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Tests\Support\RecordingPdfRenderer;

require_once __DIR__.'/Support/marches.php';

beforeEach(function () {
    mkSetUp();
    $this->travelTo(CarbonImmutable::parse('2026-12-12 10:00', 'Europe/Paris'));
    $this->renderer = new RecordingPdfRenderer;
    app()->instance(PdfRenderer::class, $this->renderer);
});

/** A commitment of one lot whose two trainees came to one or two séances. */
function rxCommitment()
{
    $c = mkCommitment();
    $lot = mkLot($c, 12);
    [$session, $seances] = cnSession(['2026-09-02', '2026-09-03']);
    [$lea, $tom] = cnFunded($c, $lot, $session, ['Léa', 'Tom']);
    cnPresent($seances, $lea);
    cnPresent([$seances[0]], $tom);

    return $c;
}

it('downloads the report of a commitment as a French CSV, with one row per lot and a total, and journals it', function () {
    $c = rxCommitment();
    $me = admin(twoFactor: true);

    $response = $this->actingAs($me)->get("/marches/{$c->id}/bilan.csv")->assertOk();

    expect($response->headers->get('Content-Disposition'))->toContain('bilan-2026-for-012-2026-12-12.csv');
    $csv = $response->streamedContent();
    expect($csv)->toStartWith("\xEF\xBB\xBF")
        ->and($csv)->toContain('Lot;Intitulé;')
        ->and($csv)->toContain('1;Lot unique;')
        ->and($csv)->toContain('Total;')
        ->and($csv)->toContain(';9;')
        ->and($csv)->toContain('135,00');
    expect(AuditLog::query()->where('event', 'marches.report.exported')->where('auditable_id', $c->id)->sole()->new_values)
        ->toBe(['format' => 'csv']);
});

it('prints the report of a commitment as a PDF', function () {
    $c = rxCommitment();

    $response = $this->actingAs(admin(twoFactor: true))->get("/marches/{$c->id}/bilan.pdf")->assertOk();

    expect($response->headers->get('Content-Type'))->toBe('application/pdf');
    $html = end($this->renderer->html);
    expect($html)->toContain('Bilan de l\'engagement')->toContain('2026-FOR-012')->toContain('Région Grand Est')
        ->toContain('Lot 1 : Lot unique')->toContain('Sans prescription')->toContain('arrêté au 12/12/2026');
});

it('downloads the nominative list to those who manage the commitment only, without any name in the journal', function () {
    $c = rxCommitment();

    $this->actingAs(userWithRole(Role::Assistant))->get("/marches/{$c->id}/stagiaires.csv")->assertForbidden();

    $response = $this->actingAs(admin(twoFactor: true))->get("/marches/{$c->id}/stagiaires.csv")->assertOk();
    expect($response->headers->get('Content-Disposition'))->toContain('stagiaires-2026-for-012-2026-12-12.csv');
    $csv = $response->streamedContent();
    expect($csv)->toContain('Nom;Prénom;')->toContain('Léa;Test;')->toContain('Tom;Test;')->toContain('30/09/2026')->toContain(';6;');
    $log = AuditLog::query()->where('event', 'marches.report.exported')->sole();
    expect($log->new_values)->toBe(['format' => 'trainees'])
        ->and(json_encode($log->toArray()))->not->toContain('Léa');
});

it('lets a reader of the commitment download its report but not its nominative list', function () {
    $c = rxCommitment();
    $reader = userWithRole(Role::Assistant);

    $this->actingAs($reader)->get("/marches/{$c->id}/bilan.csv")->assertOk();
    $this->actingAs($reader)->get("/marches/{$c->id}/stagiaires.csv")->assertForbidden();
});

it('writes numbers as numbers in the CSV: a negative remainder unquoted, hours rounded', function () {
    $c = rxCommitment();
    DB::table('commitment_lots')->where('commitment_id', $c->id)->update(['places' => 1]);

    $csv = $this->actingAs(admin(twoFactor: true))->get("/marches/{$c->id}/bilan.csv")->streamedContent();

    expect($csv)->toContain(';-1;')->not->toContain("'-1");
    expect(CommitmentReportController::hours(40))->toBe('0,67')
        ->and(CommitmentReportController::hours(5))->toBe('0,08')
        ->and(CommitmentReportController::hours(750))->toBe('12,5')
        ->and(CommitmentReportController::hours(600))->toBe('10');
});
