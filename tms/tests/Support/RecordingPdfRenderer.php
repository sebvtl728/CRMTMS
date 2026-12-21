<?php

namespace Tests\Support;

use App\Modules\Core\Documents\PdfRenderer;

/**
 * PdfRenderer of the tests that never calls Gotenberg: every HTML rendered is
 * kept and answered as a recognisable PDF (« %PDF-1.7 <tag> »: devis, cgv,
 * programme:<title>, planning:<number>, preuve or autre), every merge is kept as the list of
 * those tags, and answered « %PDF-1.7 fusion N ».
 */
class RecordingPdfRenderer extends PdfRenderer
{
    /** @var list<string> */
    public array $html = [];

    /** @var list<list<string>> */
    public array $merges = [];

    public function fromHtml(string $html, ?string $footerHtml = null): string
    {
        $this->html[] = $html;

        return '%PDF-1.7 '.self::tag($html);
    }

    public function merge(array $pdfs): string
    {
        $this->merges[] = array_map(fn (string $pdf) => substr($pdf, strlen('%PDF-1.7 ')), $pdfs);

        return '%PDF-1.7 fusion '.count($this->merges);
    }

    /** The last HTML rendered whose tag is $tag. */
    public function htmlOf(string $tag): ?string
    {
        foreach (array_reverse($this->html) as $html) {
            if (self::tag($html) === $tag) {
                return $html;
            }
        }

        return null;
    }

    public static function tag(string $html): string
    {
        return match (true) {
            preg_match('/<title>Programme ([^<]*)<\/title>/u', $html, $m) === 1 => 'programme:'.html_entity_decode($m[1]),
            preg_match('/<title>Planning ([^<]*)<\/title>/u', $html, $m) === 1 => 'planning:'.$m[1],
            str_contains($html, '<title>Preuve de signature</title>') => 'preuve',
            str_contains($html, 'Bon pour accord') => 'devis',
            str_contains($html, 'Conditions générales de vente') => 'cgv',
            default => 'autre',
        };
    }
}
