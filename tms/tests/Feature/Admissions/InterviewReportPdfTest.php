<?php

use App\Modules\Admissions\Candidatures\Candidature;
use App\Modules\Admissions\Candidatures\CandidatureFile;
use App\Modules\Admissions\Candidatures\CandidatureFiles;
use App\Modules\Admissions\Candidatures\InterviewReportPdf;
use App\Modules\Admissions\Permissions;
use App\Modules\Core\Audit\AuditLog;
use App\Modules\Core\Tenancy\TenantStorage;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/Support/admissions.php';

beforeEach(function () {
    $this->gotenbergDown = false;
    adSetUp();
    fakeImportDisk();
    config(['documents.gotenberg_url' => 'http://gotenberg:3000']);
    // A test may answer otherwise (the first matching fake wins).
    Http::fake(fn (Request $r) => (test()->gotenbergDown ?? false) === true
        ? Http::response('', 500)
        : Http::response('%PDF-1.7 entretien', 200, ['Content-Type' => 'application/pdf']));
});

/** @return array<string, mixed> */
function irInterview(array $over = []): array
{
    return ['interview_at' => '2026-11-20T14:00', 'interview_report' => 'Motivée, projet clair.', 'rqth' => true, 'adaptation_needs' => 'Pauses régulières', 'interview_pdf' => true, ...$over];
}

it('archives the interview report as a PDF when the interview card is saved', function () {
    $admin = admin(twoFactor: true);
    $c = adCandidature();

    $this->actingAs($admin)->put("/admissions/candidatures/{$c->id}", irInterview(['interviewer_user_id' => $admin->id]))
        ->assertRedirect()->assertSessionHasNoErrors()->assertSessionHas('status', 'Entretien enregistré : compte rendu PDF archivé.');

    $file = CandidatureFile::query()->where('candidature_id', $c->id)->where('kind', 'interview')->sole();
    $disk = Storage::disk(TenantStorage::DISK);
    expect($disk->get($file->path))->toBe('%PDF-1.7 entretien')
        ->and($file->sha256)->toBe(hash('sha256', '%PDF-1.7 entretien'))
        ->and($file->name)->toBe($c->number.'-entretien.pdf')
        ->and($file->uploaded_by)->toBe($admin->id)
        ->and(CandidatureFiles_isOwn($c, $file->path))->toBeTrue();

    // The HTML sent to Gotenberg: identity, training, interview, sensitive data, all escaped.
    Http::assertSent(fn (Request $r) => str_contains($r->url(), 'gotenberg:3000'));
    $html = app(InterviewReportPdf::class)->html($c->fresh());
    expect($html)->toContain('Compte rendu d\'entretien')->toContain('Léa Durand')->toContain($c->number)->toContain('CAP Cuisine')
        ->toContain('20/11/2026 à 14:00')->toContain('Motivée, projet clair.')->toContain('Pauses régulières')->toContain('Oui');

    // Downloaded from its checked archive.
    $this->get("/admissions/candidatures/{$c->id}/files/{$file->id}")->assertOk()->assertHeader('content-type', 'application/pdf');

    // No personal data in the journal.
    $logs = AuditLog::query()->where('auditable_type', 'candidature_file')->get();
    expect($logs)->not->toBeEmpty()
        ->and($logs->toJson())->not->toContain('Motivée')->not->toContain('Pauses');
});

it('keeps only the latest report, and refuses a tampered archive', function () {
    $this->actingAs(admin(twoFactor: true));
    $c = adCandidature();
    $this->put("/admissions/candidatures/{$c->id}", irInterview());
    $first = CandidatureFile::query()->where('kind', 'interview')->sole();
    $this->put("/admissions/candidatures/{$c->id}", irInterview(['interview_report' => 'Complété.']));

    $latest = CandidatureFile::query()->where('kind', 'interview')->sole();
    expect($latest->id)->not->toBe($first->id)
        ->and(Storage::disk(TenantStorage::DISK)->exists($first->path))->toBeFalse();

    Storage::disk(TenantStorage::DISK)->put($latest->path, '%PDF-1.7 altéré');
    $this->get("/admissions/candidatures/{$c->id}/files/{$latest->id}")->assertStatus(410);
});

it('saves the interview without a PDF when none is asked, or nothing is written yet', function () {
    $this->actingAs(admin(twoFactor: true));
    $c = adCandidature();

    $this->put("/admissions/candidatures/{$c->id}", irInterview(['interview_pdf' => false]))->assertSessionHas('status', 'Candidature enregistrée.');
    $this->put("/admissions/candidatures/{$c->id}", ['interview_at' => null, 'interview_report' => '', 'rqth' => false, 'adaptation_needs' => '', 'interview_pdf' => true])
        ->assertSessionHas('status', 'Candidature enregistrée.');

    expect(CandidatureFile::query()->where('kind', 'interview')->count())->toBe(0);
    Http::assertNothingSent();
});

it('keeps the interview saved when the PDF cannot be rendered', function () {
    $this->gotenbergDown = true;
    $this->actingAs(admin(twoFactor: true));
    $c = adCandidature();

    $this->put("/admissions/candidatures/{$c->id}", irInterview())
        ->assertSessionHas('status', 'Entretien enregistré, mais son PDF n\'a pas pu être produit : enregistrez à nouveau dans un instant.');
    expect($c->fresh()->interview_report)->toBe('Motivée, projet clair.')
        ->and(CandidatureFile::query()->where('kind', 'interview')->count())->toBe(0);
});

it('shows and serves the report only with the sensitive right, and never lets it be uploaded', function () {
    $this->actingAs(admin(twoFactor: true));
    $c = adCandidature();
    $this->put("/admissions/candidatures/{$c->id}", irInterview());
    $file = CandidatureFile::query()->where('kind', 'interview')->sole();

    $this->get("/admissions/candidatures/{$c->id}")->assertInertia(fn (Assert $p) => $p->where('candidature.files.0.kind', 'interview'));

    $reader = adUser([Permissions::CANDIDATURES_VIEW => null, Permissions::CANDIDATURES_UPDATE => null]);
    $this->actingAs($reader)->get("/admissions/candidatures/{$c->id}")->assertInertia(fn (Assert $p) => $p->has('candidature.files', 0));
    $this->get("/admissions/candidatures/{$c->id}/files/{$file->id}")->assertNotFound();
    // Saved by someone without the sensitive right: no PDF (he could not read it).
    $this->put("/admissions/candidatures/{$c->id}", ['interview_at' => '2026-11-21T10:00', 'interview_pdf' => true]);
    expect(CandidatureFile::query()->where('kind', 'interview')->sole()->id)->toBe($file->id);
    $this->delete("/admissions/candidatures/{$c->id}/files/{$file->id}")->assertNotFound();

    $this->actingAs(admin(twoFactor: true))->post("/admissions/candidatures/{$c->id}/files", ['kind' => 'interview', 'file' => UploadedFile::fake()->createWithContent('x.pdf', '%PDF-1.7 x')])
        ->assertSessionHasErrors('kind');
});

function CandidatureFiles_isOwn(Candidature $c, string $path): bool
{
    return CandidatureFiles::isOwnPath($c, $path);
}

it('tells the page once the interview report is archived, the dossier card waits for it', function () {
    $admin = admin(twoFactor: true);
    $c = adCandidature();

    $this->actingAs($admin)->get("/admissions/candidatures/{$c->id}")
        ->assertInertia(fn (Assert $page) => $page->where('candidature.interview_report_archived', false));

    $this->actingAs($admin)->put("/admissions/candidatures/{$c->id}", irInterview(['interviewer_user_id' => $admin->id]))->assertSessionHasNoErrors();

    $this->actingAs($admin)->get("/admissions/candidatures/{$c->id}")
        ->assertInertia(fn (Assert $page) => $page->where('candidature.interview_report_archived', true));
});

it('keeps the interview PDF from who may read the report but not the RQTH or the adaptation needs inside it', function () {
    $c = adCandidature();
    $this->actingAs(admin(twoFactor: true))->put("/admissions/candidatures/{$c->id}", irInterview());
    $file = CandidatureFile::query()->where('candidature_id', $c->id)->where('kind', 'interview')->sole();

    // The report alone: the text, never the PDF (it also prints the RQTH and the adaptation needs).
    $reader = adUser([Permissions::CANDIDATURES_VIEW => null, Permissions::CANDIDATURES_UPDATE => null, Permissions::INTERVIEW_REPORT_VIEW => null]);
    $this->actingAs($reader)->get("/admissions/candidatures/{$c->id}")->assertOk()
        ->assertInertia(fn (Assert $p) => $p->where('candidature.interview_report', 'Motivée, projet clair.')
            ->where('candidature.files', fn ($files) => collect($files)->where('kind', 'interview')->isEmpty()));
    $this->get("/admissions/candidatures/{$c->id}/files/{$file->id}")->assertNotFound();
    $this->put("/admissions/candidatures/{$c->id}", ['interview_report' => 'Revu.', 'interview_card' => true, 'interview_pdf' => true])
        ->assertSessionHas('status', 'Candidature enregistrée.');
    expect(CandidatureFile::query()->whereKey($file->id)->sole()->sha256)->toBe($file->sha256);

    // The three rights: the PDF is listed and served.
    $all = adUser([Permissions::CANDIDATURES_VIEW => null, Permissions::INTERVIEW_REPORT_VIEW => null, Permissions::RQTH_VIEW => null, Permissions::ADAPTATION_VIEW => null]);
    $this->actingAs($all)->get("/admissions/candidatures/{$c->id}/files/{$file->id}")->assertOk();
});
