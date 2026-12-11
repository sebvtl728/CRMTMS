<?php

namespace App\Modules\Core\Documents;

use App\Modules\Core\Tenancy\TenantStorage;
use Illuminate\Support\Facades\Storage;
use JsonException;
use RuntimeException;

/**
 * The exact HTML a PDF was rendered from (page and footer), archived as JSON
 * next to it (« <pdf>.source.json »): an online signature renders it again
 * with the drawn signature in the box marked by SLOT, so the signed document
 * carries the very text the signer read, without recomputing any data.
 *
 * Appendices: PDFs merged after the page in the archived document (a
 * quote's programmes and terms), archived next to it with their SHA-256
 * (« <pdf>.appendix-N.pdf ») and merged again after the signed page.
 */
final class PdfSource
{
    /** Where a template puts the signer's drawn signature (inside the signer's box). */
    public const SLOT = '<div class="signature-slot"></div>';

    /**
     * @param  list<array{path: string, sha256: string}>  $appendices
     */
    public function __construct(public readonly string $html, public readonly ?string $footer, public readonly array $appendices = []) {}

    public static function pathFor(string $pdfPath): string
    {
        return $pdfPath.'.source.json';
    }

    /**
     * Archives the source of the PDF stored at $pdfPath, with the PDFs merged
     * after its page (in order); returns its path.
     *
     * @param  list<string>  $appendices  PDF bytes
     */
    public static function store(string $pdfPath, string $html, ?string $footer, array $appendices = []): string
    {
        $disk = Storage::disk(TenantStorage::DISK);
        $stored = [];
        foreach ($appendices as $i => $pdf) {
            $stored[] = ['path' => $appendixPath = $pdfPath.'.appendix-'.($i + 1).'.pdf', 'sha256' => hash('sha256', $pdf)];
            if (! $disk->put($appendixPath, $pdf)) {
                throw new RuntimeException('A PDF appendix could not be written to the private disk.');
            }
        }
        $path = self::pathFor($pdfPath);
        $json = json_encode(['html' => $html, 'footer' => $footer, ...($stored === [] ? [] : ['appendices' => $stored])], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        if (! $disk->put($path, $json)) {
            throw new RuntimeException('The PDF source could not be written to the private disk.');
        }

        return $path;
    }

    /** The source of an archived JSON content, null when unreadable. */
    public static function parse(string $json): ?self
    {
        try {
            $data = json_decode($json, true, 8, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }
        if (! is_array($data) || ! is_string($data['html'] ?? null) || ! (is_string($data['footer'] ?? null) || ($data['footer'] ?? null) === null)) {
            return null;
        }

        $raw = $data['appendices'] ?? [];
        if (! is_array($raw)) {
            return null;
        }
        $appendices = [];
        foreach ($raw as $a) {
            if (! is_array($a) || ! is_string($a['path'] ?? null) || ! is_string($a['sha256'] ?? null)) {
                return null;
            }
            $appendices[] = ['path' => $a['path'], 'sha256' => $a['sha256']];
        }

        return new self($data['html'], $data['footer'], $appendices);
    }

    /**
     * The appendices' PDFs, in order, each checked against its SHA-256; null
     * when one is lost or altered.
     *
     * @return list<string>|null
     */
    public function appendixPdfs(): ?array
    {
        $disk = Storage::disk(TenantStorage::DISK);
        $pdfs = [];
        foreach ($this->appendices as $a) {
            $pdf = $disk->exists($a['path']) ? (string) $disk->get($a['path']) : null;
            if ($pdf === null || ! hash_equals($a['sha256'], hash('sha256', $pdf))) {
                return null;
            }
            $pdfs[] = $pdf;
        }

        return $pdfs;
    }

    public function hasSlot(): bool
    {
        return str_contains($this->html, self::SLOT);
    }

    /** The page with $html in place of the slot (first one only). */
    public function filled(string $html): string
    {
        $at = strpos($this->html, self::SLOT);

        return $at === false ? $this->html : substr_replace($this->html, $html, $at, strlen(self::SLOT));
    }
}
