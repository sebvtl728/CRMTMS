<?php

namespace App\Modules\Admissions\InfoMeetings\IdScan;

use Carbon\CarbonImmutable;
use GdImage;
use Illuminate\Support\Facades\Process;
use Throwable;

/**
 * Reads the identity of a photo of an identity document on the server, with
 * Tesseract (tesseract-ocr, in the application image) and the OCR-B model of
 * resources/ocr (Apache-2.0, see its README). The photo is handed to Tesseract
 * on its input, in memory: never written, never kept.
 *
 * The zone is at the bottom of the document: the lower half of the photo is
 * read first (a small image, read fast), upright, upside down, then a quarter
 * each way, the whole photo last. Each try's lines go to MrzReader.
 *
 * With $withText, the whole page is also read as text for DocumentIdentity,
 * twice: by Tesseract in French (model « fra » of tesseract-ocr-fra; good on
 * printed pages, keeps spaces and accents) and by RapidOCR (resources/ocr/
 * read_text.py, Python venv /opt/ocr of the image; good on cards printed on a
 * security background, like the driving licence). The AI gets both readings.
 * The slow whole-photo try of the zone is then skipped.
 */
final class ZoneOcr
{
    public const TIMEOUT_SECONDS = 20;

    /** Longest side the photo is read at (the phone sends it at this size already). */
    private const MAX_SIDE = 2000;

    /** [angle, lower half only, Tesseract page segmentation]. */
    private const ATTEMPTS = [[0, true, 6], [180, true, 6], [90, true, 6], [270, true, 6], [0, false, 3]];

    /**
     * @return array{fields: array{civility: ?string, first_name: string, last_name: string, birth_date: string}|null, seen: list<string>, text: string}
     */
    public function read(string $photo, CarbonImmutable $today, bool $withText = false): array
    {
        $size = @getimagesizefromstring($photo);
        if ($size !== false && $size[0] * $size[1] > 12_000_000) {
            // A full-size phone photo (the phone failed to reduce it): about 4 bytes a pixel in GD.
            ini_set('memory_limit', '512M');
        }
        $image = @imagecreatefromstring($photo);
        if ($image === false) {
            return ['fields' => null, 'seen' => [], 'text' => ''];
        }
        $image = self::prepared($image);
        $read = ['fields' => null, 'seen' => []];
        foreach (self::ATTEMPTS as [$angle, $lower, $mode]) {
            if ($withText && ! $lower) {
                break;
            }
            $lines = $this->lines(self::png(self::part($image, $angle, $lower)), $mode);
            if (count($lines) > count($read['seen'])) {
                $read['seen'] = $lines;
            }
            if (count($lines) >= 2 && ($fields = MrzReader::read($lines, $today)) !== null) {
                $read = ['fields' => $fields, 'seen' => $lines];
                break;
            }
        }

        return [...$read, 'text' => $withText ? $this->text(self::png($image)) : ''];
    }

    /**
     * What a failed reading saw, for the support: each line's length and its
     * shape (letters « A », digits « 9 », fillers kept; only the first five
     * characters of the first line in clear - document code and country -,
     * the identity hidden: other lines start with the birth date or the name).
     *
     * @param  list<string>  $seen
     * @return list<string>
     */
    public static function describe(array $seen): array
    {
        $mask = fn (string $l) => (string) preg_replace(['/[A-Z]/', '/[0-9]/'], ['A', '9'], $l);

        return array_map(
            fn (string $l, int $i) => ($i === 0 ? substr($l, 0, 5).$mask(substr($l, 5)) : $mask($l)).' ('.strlen($l).')',
            $seen,
            array_keys($seen),
        );
    }

    /**
     * The candidate lines of the zone Tesseract read on $png.
     *
     * @return list<string>
     */
    private function lines(string $png, int $mode): array
    {
        try {
            $result = Process::timeout(self::TIMEOUT_SECONDS)
                ->env(['OMP_THREAD_LIMIT' => '1'])
                ->input($png)
                ->run([
                    'tesseract', '--tessdata-dir', resource_path('ocr'), 'stdin', 'stdout',
                    '-l', 'ocrb', '--psm', (string) $mode,
                    '-c', 'tessedit_char_whitelist=ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789<',
                ]);
        } catch (Throwable) {
            return [];
        }
        if (! $result->successful()) {
            return [];
        }
        $lines = array_map(fn (string $l) => (string) preg_replace('/\s+/', '', $l), explode("\n", $result->output()));

        return array_values(array_filter($lines, fn (string $l) => preg_match('/^[A-Z0-9<]{26,52}$/', $l) === 1));
    }

    /** The page's two readings, each under its title ('' when neither read anything). */
    private function text(string $png): string
    {
        $readings = array_filter([
            'Lecture 1' => $this->run(['tesseract', 'stdin', 'stdout', '-l', 'fra', '--psm', '3'], $png),
            'Lecture 2' => $this->run(['/opt/ocr/bin/python', '-I', resource_path('ocr/read_text.py')], $png),
        ], fn (string $text) => $text !== '');

        return implode("\n\n", array_map(fn (string $title, string $text) => "{$title} :\n{$text}", array_keys($readings), $readings));
    }

    /**
     * The non-blank lines a reader printed for $png ('' on failure).
     *
     * @param  list<string>  $command
     */
    private function run(array $command, string $png): string
    {
        try {
            $result = Process::timeout(self::TIMEOUT_SECONDS)->env(['OMP_THREAD_LIMIT' => '1'])->input($png)->run($command);
        } catch (Throwable) {
            return '';
        }
        if (! $result->successful()) {
            return '';
        }

        return implode("\n", array_filter(array_map('trim', explode("\n", $result->output())), fn (string $l) => $l !== ''));
    }

    /**
     * At most MAX_SIDE on the long side, in grey with more contrast. The
     * reduction is resampled (every source pixel counts): a crude one breaks
     * fine print into jagged pixels the OCR cannot read.
     */
    private static function prepared(GdImage $image): GdImage
    {
        $width = imagesx($image);
        $height = imagesy($image);
        $scale = min(1, self::MAX_SIDE / max($width, $height));
        if ($scale < 1) {
            $small = imagecreatetruecolor(max(1, (int) round($width * $scale)), max(1, (int) round($height * $scale)));
            imagecopyresampled($small, $image, 0, 0, 0, 0, imagesx($small), imagesy($small), $width, $height);
            $image = $small;
        }
        imagefilter($image, IMG_FILTER_GRAYSCALE);
        imagefilter($image, IMG_FILTER_CONTRAST, -30);

        return $image;
    }

    private static function part(GdImage $image, int $angle, bool $lower): GdImage
    {
        $turned = $angle === 0 ? $image : (imagerotate($image, $angle, 0) ?: $image);
        if (! $lower) {
            return $turned;
        }
        $top = (int) round(imagesy($turned) * 0.45);

        return imagecrop($turned, ['x' => 0, 'y' => $top, 'width' => imagesx($turned), 'height' => imagesy($turned) - $top]) ?: $turned;
    }

    private static function png(GdImage $image): string
    {
        ob_start();
        imagepng($image, null, 1);

        return (string) ob_get_clean();
    }
}
