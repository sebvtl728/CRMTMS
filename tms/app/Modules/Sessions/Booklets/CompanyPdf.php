<?php

namespace App\Modules\Sessions\Booklets;

use App\Exceptions\UserFacingHttpException;
use App\Modules\Core\Documents\PdfRenderer;
use App\Modules\Core\Tenancy\TenantStorage;
use App\Modules\Sessions\Public\FollowUpBooklets;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;

/**
 * The apprenticeship booklet PDF of an apprentice (template
 * documents/apprenticeship-booklet, its data keys unchanged): the header
 * given by the module of the contract (FollowUpBooklets::companyPdfHeader:
 * cover, partners, contract, modules and exemptions, planning, team,
 * director's note, annexes merged as they are), then the monthly pages of
 * the whole contract (company page, centre page of the months the centre
 * lists) with their signatures (the legal representative's only for a
 * month he signs), the grid (centre and company columns) and the visits
 * with their signatures on site. An archive, not a form: only what was
 * typed and how each part was signed (online, on site, on paper, or not),
 * never a blank line to fill by hand. Rendered on demand, never stored.
 */
final class CompanyPdf
{
    public const NO_CONTRACT = 'Saisissez d\'abord le contrat d\'alternance : le livret en reprend l\'employeur, le tuteur et les dates.';

    public function __construct(
        private readonly PdfRenderer $renderer,
        private readonly FollowUpGrid $grid,
    ) {}

    /**
     * @return array{pdf: string, file_name: string}
     *
     * @throws UserFacingHttpException 409 without an alternance contract of this apprentice
     */
    public function render(string $dossierId, string $personId): array
    {
        $header = FollowUpBooklets::companyPdfHeader($dossierId, $personId) ?? throw new UserFacingHttpException(409, self::NO_CONTRACT);
        $data = $this->data($dossierId, $personId, $header['data']);
        $footer = view('documents.document-footer', ['label' => 'Livret d\'apprentissage - '.($data['apprentice']['name'] ?? '')])->render();

        $pdf = $header['annexes'] === []
            ? $this->renderer->fromHtml($this->html($data, 'all'), $footer)
            : $this->renderer->merge([
                $this->renderer->fromHtml($this->html($data, 'front'), $footer),
                ...$header['annexes'],
                $this->renderer->fromHtml($this->html($data, 'follow'), $footer),
            ]);

        return ['pdf' => $pdf, 'file_name' => $header['file_name']];
    }

    /**
     * What the template receives: the header, then the months, the grid and the visits.
     *
     * @param  array<string, mixed>  $header
     * @return array<string, mixed>
     */
    public function data(string $dossierId, string $personId, array $header): array
    {
        $months = array_map(function (array $m): array {
            $pages = [FollowUpPage::COMPANY => [
                'entries' => $m['page']['entries'],
                'observations' => $m['page']['observations'],
                'apprentice' => self::signature($m['page']['trainee']),
                'tutor' => self::signature($m['page']['tutor']),
                // Only for a month he signs (or signed).
                'legal' => $m['legal_required'] || $m['page']['legal']['status'] !== 'none' ? self::signature($m['page']['legal']) : null,
                'visa' => $m['page']['visa'],
            ]];
            if ($m['centre'] !== null) {
                $pages[FollowUpPage::CENTRE] = [
                    'entries' => $m['centre']['entries'],
                    'observations' => $m['centre']['observations'],
                    'apprentice' => self::signature($m['centre']['trainee']),
                    'tutor' => null,
                    'legal' => null,
                    'visa' => $m['centre']['visa'],
                ];
            }

            return [
                'label' => $m['label'],
                'places' => array_keys($pages),
                'centre_hours' => $m['centre'] !== null && $m['centre']['minutes'] > 0 ? self::hours((string) round($m['centre']['minutes'] / 60, 2)) : null,
                'pages' => $pages,
            ];
        }, CompanyPages::months($dossierId, $personId, wholeContract: true));

        return [
            ...$header,
            'grid' => $this->grid->tree($dossierId, $personId, [FollowUpPage::CENTRE, FollowUpPage::COMPANY])['types'],
            'visits' => array_map(fn (array $v) => [
                ...$v,
                'visited_on' => CarbonImmutable::parse($v['visited_on'])->format('d/m/Y'),
                'tutor' => $v['tutor'] === null ? null : [...$v['tutor'], 'drawing' => self::dataUri($v['tutor']['drawing'])],
                'trainee' => $v['trainee'] === null ? null : [...$v['trainee'], 'drawing' => self::dataUri($v['trainee']['drawing'])],
            ], FollowUpVisits::list($dossierId, $personId)),
            'months' => $months,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  'all'|'front'|'follow'  $part
     */
    private function html(array $data, string $part): string
    {
        return view('documents.apprenticeship-booklet', [...$data, 'part' => $part])->render();
    }

    /**
     * A signature state with its drawing as a data URI (read from the
     * archive; null when missing).
     *
     * @param  array{status: string, at: ?string, name: ?string, drawing: ?string, on_site: bool}  $state
     * @return array{status: string, at: ?string, name: ?string, drawing: ?string, on_site: bool}
     */
    private static function signature(array $state): array
    {
        return [...$state, 'drawing' => self::dataUri($state['drawing'])];
    }

    private static function dataUri(?string $path): ?string
    {
        $bytes = $path === null ? null : Storage::disk(TenantStorage::DISK)->get($path);

        return is_string($bytes) && $bytes !== '' ? 'data:image/png;base64,'.base64_encode($bytes) : null;
    }

    /** « 12 », « 7,5 » hours. */
    private static function hours(string $hours): ?string
    {
        return $hours === '' ? null : rtrim(rtrim(number_format((float) $hours, 2, ',', ' '), '0'), ',');
    }
}
