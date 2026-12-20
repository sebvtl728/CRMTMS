<?php

namespace App\Modules\Sessions\Booklets\Opening;

use App\Exceptions\UserFacingHttpException;
use App\Modules\Core\Documents\PdfRenderer;
use App\Modules\Core\Tenancy\TenantStorage;
use App\Modules\Sessions\Booklets\BookletSubject;
use App\Modules\Sessions\Booklets\CompanyPdf;
use App\Modules\Sessions\Booklets\Templates\BookletKind;
use App\Modules\Sessions\Booklets\Templates\BookletTemplates;
use App\Modules\Sessions\Booklets\Templates\BookletText;
use App\Modules\Sessions\Booklets\Templates\TemplateParts;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;

/**
 * The PDF of a signed opening: each document exactly as it was signed (read
 * from the commitments, never from the template; two versions when two
 * signers read two texts), the annexes as they are, then the signatures and
 * the centre's visa. Everyone receives it: it holds no address nor phone.
 */
final class OpeningArchive
{
    public const MODES = ['online' => 'Signé en ligne', 'on_site' => 'Signé sur place', 'paper' => 'Signé sur papier'];

    public function __construct(private readonly PdfRenderer $renderer, private readonly BookletSubject $subject) {}

    /**
     * @param  list<Commitment>  $rows  the signatures, former ones last
     */
    public function render(FollowUpBooklet $booklet, array $rows, string $visaBy, CarbonImmutable $visaAt): string
    {
        $kind = $booklet->kind;
        $header = $this->subject->of($booklet->dossier_id, $booklet->person_id, $kind)['header']
            ?? throw new UserFacingHttpException(409, $kind === BookletKind::Alternance ? CompanyPdf::NO_CONTRACT : BookletOpening::NO_BOOKLET);
        $base = ['kind' => $kind, 'company' => $header['company'], 'apprentice' => $header['apprentice']['name'], 'employer' => $header['employer']['label'] ?? null,
            'training' => $header['training']['title'], 'contract' => $header['contract'], 'title' => $booklet->content['cover_title'] ?? $kind->coverTitle()];
        $footer = view('documents.document-footer', ['label' => 'Ouverture du '.$kind->booklet().' - '.$base['apprentice']])->render();
        $print = fn (array $documents, bool $first, ?array $signatures) => $this->renderer->fromHtml(view('documents.booklet-opening', [
            ...$base, 'documents' => $documents, 'first' => $first, 'signatures' => $signatures,
            'visa' => ['by' => $visaBy, 'at' => $visaAt->setTimezone('Europe/Paris')->format('d/m/Y à H:i')],
        ])->render(), $footer);

        $pdfs = [];
        $run = [];
        foreach ($this->documents($booklet, $rows) as $document) {
            if ($document['type'] !== TemplateParts::PDF) {
                $run[] = [...$document, 'html' => BookletText::blocksHtml($document['blocks'])];

                continue;
            }
            $bytes = BookletTemplates::pdfBytes($document) ?? throw new UserFacingHttpException(409, OpeningParties::NO_FILE);
            if ($run !== [] || $pdfs === []) {
                $pdfs[] = $print($run, $pdfs === [], null);
                $run = [];
            }
            $pdfs[] = $bytes;
        }
        $pdfs[] = $print($run, $pdfs === [], array_map(fn (Commitment $row) => self::signature($row, $kind), $rows));

        return count($pdfs) === 1 ? $pdfs[0] : $this->renderer->merge($pdfs);
    }

    /**
     * How the parts of a booklet were signed at its opening, for the whole
     * booklet's PDF: part id => the signed text and the signatures.
     *
     * @return array<string, array{blocks: ?list<array{kind: string, lines: list<string>}>, signatures: list<array<string, mixed>>}>
     */
    public static function byPart(FollowUpBooklet $booklet): array
    {
        $out = [];
        foreach (Commitment::query()->where('booklet_id', $booklet->id)->whereNotNull('signed_at')->orderBy('signed_at')->orderBy('id')->get() as $row) {
            $signature = self::signature($row, $booklet->kind);
            foreach ($row->documents ?? [] as $document) {
                $out[$document['id']] ??= ['blocks' => $document['blocks'] ?? null, 'signatures' => []];
                $out[$document['id']]['signatures'][] = $signature;
            }
        }

        return $out;
    }

    /** @return array{label: string, name: ?string, title: ?string, how: string, at: string, drawing: ?string, documents: list<string>, hash: ?string} */
    private static function signature(Commitment $row, BookletKind $kind): array
    {
        $bytes = $row->signature_path === null ? null : Storage::disk(TenantStorage::DISK)->get($row->signature_path);

        return [
            'label' => OpeningParties::label($row->covers, $kind),
            'name' => $row->signer_name,
            'title' => $row->signer_title,
            'how' => self::MODES[$row->mode] ?? '',
            'at' => (string) $row->signed_at?->setTimezone('Europe/Paris')->format('d/m/Y à H:i'),
            'drawing' => is_string($bytes) && $bytes !== '' ? 'data:image/png;base64,'.base64_encode($bytes) : null,
            'documents' => array_column($row->documents ?? [], 'title'),
            'hash' => $row->documents_hash,
        ];
    }

    /**
     * The distinct documents signed, in the order of the booklet, each with who signed it.
     *
     * @param  list<Commitment>  $rows
     * @return list<array<string, mixed>>
     */
    private function documents(FollowUpBooklet $booklet, array $rows): array
    {
        $versions = [];
        foreach ($rows as $row) {
            foreach ($row->documents ?? [] as $document) {
                $key = OpeningParties::hash([$document]);
                $versions[$document['id']][$key] ??= [...$document, 'signed_by' => []];
                $versions[$document['id']][$key]['signed_by'][] = $row->signer_name.' ('.mb_strtolower(OpeningParties::label($row->covers, $booklet->kind)).')';
            }
        }
        $out = [];
        foreach (array_column($booklet->content['parts'], 'id') as $id) {
            array_push($out, ...array_values($versions[$id] ?? []));
        }

        return $out;
    }
}
