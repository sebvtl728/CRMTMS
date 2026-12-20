<?php

namespace App\Modules\Sessions\Booklets;

use App\Exceptions\UserFacingHttpException;
use App\Modules\Core\Documents\PdfRenderer;
use App\Modules\Core\Tenancy\TenantStorage;
use App\Modules\Sessions\Booklets\Journal\MonthJournal;
use App\Modules\Sessions\Booklets\Opening\BookletOpening;
use App\Modules\Sessions\Booklets\Opening\OpeningArchive;
use App\Modules\Sessions\Booklets\Templates\BookletTemplates;
use App\Modules\Sessions\Booklets\Templates\BookletText;
use App\Modules\Sessions\Booklets\Templates\TemplateParts;
use App\Modules\Sessions\Public\FollowUpBooklets;
use App\Modules\Sessions\Public\Paperwork;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;

/**
 * The apprenticeship booklet PDF of an apprentice (template
 * documents/apprenticeship-booklet, its data keys unchanged): the header
 * given by the module of the contract (FollowUpBooklets::companyPdfHeader:
 * partners, contract, modules and exemptions, planning) laid out by the
 * template of the training (BookletTemplates: cover, team, texts, annexes
 * merged as they are, order of the parts), with the monthly pages of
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
        private readonly BookletTemplates $templates,
    ) {}

    /**
     * @return array{pdf: string, file_name: string}
     *
     * @throws UserFacingHttpException 409 without an alternance contract of this apprentice
     */
    public function render(string $dossierId, string $personId): array
    {
        $header = FollowUpBooklets::companyPdfHeader($dossierId, $personId) ?? throw new UserFacingHttpException(409, self::NO_CONTRACT);
        $trainingId = Paperwork::alternance($dossierId)['training_id'] ?? null;
        // Once opened, the booklet keeps its own texts: as signed for the parts signed.
        $booklet = BookletOpening::bookletOf($dossierId, $personId);
        $content = $booklet === null ? BookletTemplates::content($this->templates->forTraining(is_string($trainingId) ? $trainingId : null))
            : [...$booklet->content, 'signed' => OpeningArchive::byPart($booklet)];

        return ['pdf' => $this->assemble($this->data($dossierId, $personId, $header['data']), $content), 'file_name' => $header['file_name']];
    }

    /**
     * The parts of the template in their order: those that are printed here
     * in runs, the annexes between them merged as they are. An annex whose
     * file is missing or changed is skipped, never the whole booklet.
     *
     * @param  array<string, mixed>  $data  data()
     * @param  array<string, mixed>  $content  BookletTemplates::content
     */
    public function assemble(array $data, array $content): string
    {
        $footer = view('documents.document-footer', ['label' => 'Livret d\'apprentissage - '.($data['apprentice']['name'] ?? '')])->render();
        // Runs of parts printed here (lists), separated by the bytes of the annexes.
        $runs = [[]];
        foreach (self::printed($data, $content) as $part) {
            if ($part['type'] !== TemplateParts::PDF) {
                $runs[array_key_last($runs)][] = $part;
            } elseif (($bytes = BookletTemplates::pdfBytes($part)) !== null) {
                array_push($runs, $bytes, []);
            }
        }
        $pdfs = [];
        foreach ($runs as $i => $run) {
            if (is_string($run)) {
                $pdfs[] = $run;
            } elseif ($run !== [] || $i === 0) {
                $pdfs[] = $this->renderer->fromHtml($this->html($data, $content, $run, cover: $i === 0), $footer);
            }
        }

        return count($pdfs) === 1 ? $pdfs[0] : $this->renderer->merge($pdfs);
    }

    /**
     * The parts shown, the texts converted (BookletText); an empty grid is not printed.
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $content
     * @return list<array<string, mixed>>
     */
    private static function printed(array $data, array $content): array
    {
        $fields = self::fields($data);

        return array_values(array_map(
            fn (array $p) => isset($p['body']) ? [...$p, 'signatures' => $content['signed'][$p['id']]['signatures'] ?? [],
                'html' => isset($content['signed'][$p['id']]['blocks']) ? BookletText::blocksHtml($content['signed'][$p['id']]['blocks']) : BookletText::html($p['body'], $fields)] : $p,
            array_filter($content['parts'], fn (array $p) => $p['enabled'] && ! ($p['type'] === 'grid' && $data['grid'] === [])),
        ));
    }

    /**
     * The values of the fields of the texts.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, ?string>
     */
    public static function fields(array $data): array
    {
        return [
            'apprenti' => $data['apprentice']['name'] ?? null,
            'entreprise' => $data['employer']['label'] ?? null,
            'tuteur' => $data['tutor']['label'] ?? null,
            'representant_legal' => trim(($data['legal']['first_name'] ?? '').' '.($data['legal']['last_name'] ?? '')),
            'formation' => $data['training']['title'] ?? null,
            'debut' => $data['contract']['starts_on'] ?? null,
            'fin' => $data['contract']['ends_on'] ?? null,
            'organisme' => $data['company']['name'] ?? null,
        ];
    }

    /**
     * What the template receives: the header, then the months, the grid and the visits.
     *
     * @param  array<string, mixed>  $header
     * @return array<string, mixed>
     */
    public function data(string $dossierId, string $personId, array $header): array
    {
        $journals = MonthJournal::forMany([['dossier_id' => $dossierId, 'person_id' => $personId]])[BookletProfile::key($dossierId, $personId)] ?? [];
        $months = array_map(function (array $m) use ($journals): array {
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
                    'journal' => MonthJournal::printed($journals[$m['month']] ?? null),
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
     * @param  array<string, mixed>  $content
     * @param  list<array<string, mixed>>  $parts
     */
    public function html(array $data, array $content, ?array $parts = null, bool $cover = true): string
    {
        $printed = self::printed($data, $content);

        return view('documents.apprenticeship-booklet', [
            ...$data,
            'cover_title' => $content['cover_title'], 'director_note' => $content['director_note'], 'team' => $content['team'],
            'logos' => $cover ? BookletTemplates::logoUris($content['logos']) : [],
            // The default template prints the booklet as it always was: no summary.
            'summary' => $content['is_default'] ? [] : array_column($printed, 'title'),
            'cover' => $cover,
            'parts' => $parts ?? array_values(array_filter($printed, fn (array $p) => $p['type'] !== TemplateParts::PDF)),
        ])->render();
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
