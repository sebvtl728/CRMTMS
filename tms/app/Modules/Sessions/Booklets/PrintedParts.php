<?php

namespace App\Modules\Sessions\Booklets;

use App\Modules\Core\Documents\PdfRenderer;
use App\Modules\Sessions\Booklets\Templates\BookletTemplates;
use App\Modules\Sessions\Booklets\Templates\BookletText;
use App\Modules\Sessions\Booklets\Templates\TemplateParts;

/** The parts of a template as they are printed in a booklet, whatever its kind. */
final class PrintedParts
{
    public function __construct(private readonly PdfRenderer $renderer) {}

    /**
     * The parts shown, the texts converted (BookletText), as signed for those
     * signed; the filled parts listed in $empty are not printed.
     *
     * @param  array<string, mixed>  $content  BookletTemplates::content, « signed »: OpeningArchive::byPart
     * @param  array<string, ?string>  $fields
     * @param  list<string>  $empty
     * @return list<array<string, mixed>>
     */
    public static function of(array $content, array $fields, array $empty): array
    {
        return array_values(array_map(
            fn (array $p) => isset($p['body']) ? [...$p, 'signatures' => $content['signed'][$p['id']]['signatures'] ?? [],
                'html' => isset($content['signed'][$p['id']]['blocks']) ? BookletText::blocksHtml($content['signed'][$p['id']]['blocks']) : BookletText::html($p['body'], $fields)] : $p,
            array_filter($content['parts'], fn (array $p) => $p['enabled'] && ! in_array($p['type'], $empty, true)),
        ));
    }

    /**
     * One PDF: the parts printed here in runs, the annexes between them
     * merged as they are. An annex whose file is missing or changed is
     * skipped, never the whole booklet.
     *
     * @param  list<array<string, mixed>>  $parts  of()
     * @param  \Closure(list<array<string, mixed>>, bool): string  $html  a run, the first one or not => its page
     */
    public function pdf(array $parts, \Closure $html, string $footer): string
    {
        // Runs of parts printed here (lists), separated by the bytes of the annexes.
        $runs = [[]];
        foreach ($parts as $part) {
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
                $pdfs[] = $this->renderer->fromHtml($html($run, $i === 0), $footer);
            }
        }

        return count($pdfs) === 1 ? $pdfs[0] : $this->renderer->merge($pdfs);
    }
}
