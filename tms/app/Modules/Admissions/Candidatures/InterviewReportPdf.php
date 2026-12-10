<?php

namespace App\Modules\Admissions\Candidatures;

use App\Exceptions\UserFacingHttpException;
use App\Modules\Catalogue\Trainings;
use App\Modules\Core\Companies\Brand;
use App\Modules\Core\Companies\CompanyBranding;
use App\Modules\Core\Documents\PdfRenderer;
use App\Modules\Core\Tenancy\TenantStorage;
use App\Modules\Core\Users\User;
use App\Modules\Crm\Public\Fiches;
use Illuminate\Support\Facades\Storage;

/**
 * The interview report of a candidature as a PDF (Gotenberg), produced when
 * the « Entretien » card is saved and archived as its candidature_files
 * « interview » (one, the latest; sha256 checked when served): candidate,
 * training, date, interviewer, report, RQTH and adaptation needs. Sensitive:
 * listed and served only with admissions.sensitive.view. Every value is
 * escaped ({{ }} only).
 */
final class InterviewReportPdf
{
    public const LOST = 'Le compte rendu archivé est introuvable ou altéré : enregistrez à nouveau la carte Entretien.';

    public function __construct(
        private readonly PdfRenderer $renderer,
        private readonly CompanyBranding $branding,
        private readonly CandidatureFiles $files,
    ) {}

    /** Whether the candidature has an interview to put on paper. */
    public static function hasContent(Candidature $c): bool
    {
        return $c->interview_at !== null || trim((string) $c->interview_report) !== '' || $c->rqth || trim((string) $c->adaptation_needs) !== '';
    }

    public function archive(Candidature $candidature, User $by): CandidatureFile
    {
        $bytes = $this->renderer->fromHtml($this->html($candidature));

        return $this->files->storeGenerated($candidature, CandidatureFile::INTERVIEW, $bytes, $candidature->number.'-entretien.pdf', $by);
    }

    /** The archived PDF, only if its content still matches its sha256 (410 otherwise). */
    public static function read(CandidatureFile $file): string
    {
        $disk = Storage::disk(TenantStorage::DISK);
        $candidature = Candidature::withTrashed()->findOrFail($file->candidature_id);
        $content = CandidatureFiles::isOwnPath($candidature, $file->path) && $disk->exists($file->path) ? $disk->get($file->path) : null;
        if ($content === null || $file->sha256 === null || ! hash_equals($file->sha256, hash('sha256', $content))) {
            throw new UserFacingHttpException(410, self::LOST);
        }

        return $content;
    }

    public function html(Candidature $c): string
    {
        $person = app(Fiches::class)->personLabels([$c->person_id])[$c->person_id] ?? null;
        $training = $c->training_id === null ? null : app(Trainings::class)->find($c->training_id);
        $interviewer = $c->interviewer_user_id === null ? null : User::query()->find($c->interviewer_user_id);
        $company = Brand::company();

        return view('documents.interview-report', [
            'company' => ['name' => $company->name ?? '', 'logo' => $company === null ? null : $this->branding->logoDataUri($company)],
            'candidate' => (string) ($person['label'] ?? 'Personne anonymisée'),
            'number' => $c->number,
            'training' => $training?->title,
            'positioning' => $c->positioning_result,
            'at' => $c->interview_at?->setTimezone('Europe/Paris')->format('d/m/Y à H:i'),
            'interviewer' => $interviewer?->name,
            'report' => $c->interview_report,
            'rqth' => $c->rqth,
            'adaptation' => $c->adaptation_needs,
            'printed' => now('Europe/Paris')->format('d/m/Y à H:i'),
        ])->render();
    }
}
