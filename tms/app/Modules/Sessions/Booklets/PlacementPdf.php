<?php

namespace App\Modules\Sessions\Booklets;

use App\Modules\Core\Companies\Brand;
use App\Modules\Core\Companies\CompanyBranding;
use App\Modules\Core\Documents\PdfRenderer;
use App\Modules\Core\Tenancy\TenantStorage;
use App\Modules\Crm\Public\Fiches;
use App\Modules\Sessions\Dossiers\Dossier;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * The placement part of the follow-up booklet of a trainee as a PDF: one
 * section per placement (PlacementPages::of: his own dates, entreprise,
 * tutor), with the missions he described, the tutor's appreciation, the
 * placement column of the grid for that period and both signatures.
 * Rendered on demand by Gotenberg, never stored.
 */
final class PlacementPdf
{
    public function __construct(
        private readonly PdfRenderer $renderer,
        private readonly CompanyBranding $branding,
        private readonly Fiches $fiches,
        private readonly FollowUpGrid $grid,
    ) {}

    public static function fileName(string $trainee): string
    {
        return 'livret-de-stage-'.Str::slug($trainee).'.pdf';
    }

    public function trainee(string $personId): string
    {
        return $this->fiches->personLabels([$personId])[$personId]['label'] ?? 'Stagiaire';
    }

    public function pdf(string $dossierId, string $personId): string
    {
        $name = $this->trainee($personId);
        $footer = view('documents.document-footer', ['label' => 'Livret de stage - '.$name])->render();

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
        $day = fn (string $date) => CarbonImmutable::createFromFormat('!Y-m-d', $date, 'Europe/Paris')->format('d/m/Y');
        $at = fn (?CarbonImmutable $moment) => $moment?->setTimezone('Europe/Paris')->format('d/m/Y');
        $placements = PlacementPages::of($dossierId, $personId);
        $grid = $this->grid->tree($dossierId, $personId, [], array_column($placements, 'period_id'));

        $sections = array_map(function (array $p) use ($drawing, $day, $at): array {
            /** @var FollowUpPage|null $page */
            $page = $p['page'];
            $signature = fn (string $signer) => [
                'at' => $page === null ? null : $at($page->{$signer.'_signed_at'}),
                'paper' => $page !== null && $page->{$signer.'_paper'},
                'drawing' => $page === null ? null : $drawing($page->{$signer.'_signature_path'}),
                // The name frozen at the online signature, never the current tutor.
                'name' => $page?->{$signer.'_signed_at'} === null ? null : $page->{$signer.'_signer_name'},
            ];

            return [
                'id' => $p['period_id'],
                'label' => $p['label'],
                'from' => $day($p['from']),
                'to' => $day($p['to']),
                'host' => $p['host'],
                'tutor' => $p['tutor']['label'] ?? null,
                'missions' => is_string($page?->entries['missions'] ?? null) ? $page->entries['missions'] : null,
                'appreciation' => is_string($page?->observations['appreciation'] ?? null) ? $page->observations['appreciation'] : null,
                'trainee' => $signature(FollowUpLink::TRAINEE),
                'tutor_signature' => $signature(FollowUpLink::TUTOR),
            ];
        }, $placements);

        return view('documents.follow-up-booklet-placement', [
            // The shared header of the training documents (documents/partials/training-header).
            'title' => 'Livret de stage',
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
            'placements' => $sections,
            'grid' => $grid,
        ])->render();
    }
}
