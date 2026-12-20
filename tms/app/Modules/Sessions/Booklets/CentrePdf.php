<?php

namespace App\Modules\Sessions\Booklets;

use App\Modules\Catalogue\Trainings;
use App\Modules\Core\Companies\Brand;
use App\Modules\Core\Companies\CompanyBranding;
use App\Modules\Core\Documents\PdfRenderer;
use App\Modules\Core\Tenancy\TenantStorage;
use App\Modules\Crm\Public\Fiches;
use App\Modules\Sessions\Booklets\Journal\MonthJournal;
use App\Modules\Sessions\Dossiers\Dossier;
use App\Modules\Sessions\Sessions\TrainingSession;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * The centre part of the follow-up booklet of a trainee as a PDF: every
 * month (hours at the centre, what the trainee typed, the trainer's
 * observations, signatures, visa) then the centre column of the competence
 * grid. Rendered on demand by Gotenberg, never stored.
 */
final class CentrePdf
{
    public function __construct(
        private readonly PdfRenderer $renderer,
        private readonly CompanyBranding $branding,
        private readonly Fiches $fiches,
        private readonly FollowUpGrid $grid,
    ) {}

    public static function fileName(string $trainee): string
    {
        return 'livret-de-suivi-centre-'.Str::slug($trainee).'.pdf';
    }

    public function trainee(string $personId): string
    {
        return $this->fiches->personLabels([$personId])[$personId]['label'] ?? 'Stagiaire';
    }

    public function pdf(string $dossierId, string $personId): string
    {
        $name = $this->trainee($personId);
        $footer = view('documents.document-footer', ['label' => 'Livret de suivi - '.$name])->render();

        return $this->renderer->fromHtml($this->html($dossierId, $personId, $name), $footer);
    }

    public function html(string $dossierId, string $personId, string $name): string
    {
        $company = Brand::company();
        $disk = Storage::disk(TenantStorage::DISK);
        $drawing = function (?string $path) use ($disk): ?string {
            $bytes = $path === null ? null : $disk->get($path);

            return is_string($bytes) && $bytes !== '' ? 'data:image/png;base64,'.base64_encode($bytes) : null;
        };
        $trainee = CentrePages::traineeParts($dossierId, $personId);
        $journals = MonthJournal::forMany([['dossier_id' => $dossierId, 'person_id' => $personId]])[BookletProfile::key($dossierId, $personId)] ?? [];
        $months = array_map(function (array $m) use ($trainee, $drawing, $journals): array {
            $own = $trainee[$m['month']] ?? null;

            return [
                ...$m,
                'hours' => self::hours($m['minutes']),
                'journal' => MonthJournal::printed($journals[$m['month']] ?? null),
                'entries' => $own['entries'] ?? [],
                'trainee_signed_at' => ($own['signed_at'] ?? null)?->setTimezone('Europe/Paris')->format('d/m/Y'),
                'trainee_paper' => $own['paper'] ?? false,
                'trainee_on_site' => $own['on_site'] ?? false,
                'trainee_drawing' => $drawing($own['signature_path'] ?? null),
            ];
        }, CentrePages::months($dossierId, $personId, whole: true));

        $sessions = TrainingSession::withTrashed()
            ->whereKey(array_map(fn ($e) => $e->training_session_id, BookletProfile::centreEnrolments($dossierId, $personId)))
            ->orderBy('starts_on')->get();
        $titles = app(Trainings::class)->findMany($sessions->pluck('training_id')->unique()->values()->all());

        return view('documents.follow-up-booklet-centre', [
            // The shared header of the training documents (documents/partials/training-header).
            'title' => 'Livret de suivi',
            'number' => null,
            'issued_on' => CarbonImmutable::now('Europe/Paris')->format('d/m/Y'),
            'dossier_number' => Dossier::withTrashed()->whereKey($dossierId)->value('number'),
            'company' => [
                'name' => $company === null ? '' : $company->name,
                'logo' => $company === null ? null : $this->branding->logoDataUri($company),
                'address' => $company === null ? [] : array_values(array_filter([$company->address_line1, $company->address_line2,
                    trim(($company->address_postal_code ?? '').' '.($company->address_city ?? ''))], fn (?string $l) => $l !== null && trim($l) !== '')),
                'nda_number' => $company?->nda_number,
            ],
            'trainee' => $name,
            'sessions' => $sessions->map(fn (TrainingSession $s) => [
                'label' => $s->label($titles[$s->training_id]->title ?? null),
                'dates' => $s->starts_on->format('d/m/Y').' au '.$s->ends_on->format('d/m/Y'),
            ])->values()->all(),
            'weeks' => CentrePages::WEEKS,
            'months' => $months,
            'grid' => $this->grid->tree($dossierId, $personId, [FollowUpPage::CENTRE]),
        ])->render();
    }

    /** « 3 h », « 3 h 30 ». */
    private static function hours(int $minutes): string
    {
        $m = $minutes % 60;

        return intdiv($minutes, 60).' h'.($m === 0 ? '' : ' '.str_pad((string) $m, 2, '0', STR_PAD_LEFT));
    }
}
