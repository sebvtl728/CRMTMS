<?php

namespace App\Modules\Sessions\Archive;

use App\Exceptions\UserFacingHttpException;
use App\Modules\Core\Companies\Brand;
use App\Modules\Core\Documents\PdfRenderer;
use App\Modules\Core\Documents\PdfRenderingFailed;
use App\Modules\Core\Users\User;
use App\Modules\Crm\Public\Fiches;
use App\Modules\Qualite\Public\Indicators;
use App\Modules\Sessions\Public\ArchiveFamily;
use App\Modules\Sessions\Public\ArchiveFile;
use App\Modules\Sessions\Public\ArchivePieces;
use App\Modules\Sessions\Public\Paperwork;
use App\Modules\Sessions\Public\RealisedHours;
use App\Modules\Sessions\Public\SessionLookup;
use App\Modules\Sessions\Sessions\TrainingSession;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;
use ZipArchive;

/**
 * Builds the ZIP of the archive of a session: sommaire.pdf and one folder
 * per family of pieces. A piece that cannot be read (lost, altered, not
 * rendered) is named in the summary and never stops the others; without a
 * summary there is no archive.
 */
final class SessionArchiveBuilder
{
    public function __construct(private readonly PdfRenderer $renderer) {}

    /** The path of a temporary ZIP, to be moved or deleted by the caller. */
    public function build(TrainingSession $session, User $viewer, bool $withProofs): string
    {
        $work = sys_get_temp_dir().'/session-archive-'.bin2hex(random_bytes(8));
        if (! mkdir($work, 0700)) {
            throw new RuntimeException('Temporary folder unavailable.');
        }
        try {
            $entries = [];
            $families = [];
            foreach (ArchivePieces::for($session->id, $viewer) as $family) {
                [$files, $read] = $this->files($family, $withProofs, $work, count($entries));
                $entries += $read;
                $families[] = [
                    'title' => $family->title, 'folder' => $family->folder, 'state' => $family->state, 'state_label' => ArchiveFamily::STATES[$family->state],
                    'text' => $family->text, 'indicators' => array_map(Indicators::label(...), $family->indicators), 'files' => $files,
                    'left_out' => $family->sensitive && $family->files !== null && ! $withProofs,
                ];
            }
            $summary = $this->renderer->fromHtml($this->summary($session, $viewer, $families));

            $path = $work.'.zip';
            $zip = new ZipArchive;
            if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('ZIP unavailable.');
            }
            $zip->addFromString('sommaire.pdf', $summary);
            foreach ($entries as $entry => $file) {
                $zip->addFile($file, $entry);
            }
            if (! $zip->close()) {
                @unlink($path);
                throw new RuntimeException('ZIP not written.');
            }

            return $path;
        } finally {
            array_map(unlink(...), glob($work.'/*') ?: []);
            @rmdir($work);
        }
    }

    /**
     * The files of a family, written one by one to the work folder (never
     * all in memory).
     *
     * @return array{0: list<array{name: string, origin: string, error: ?string}>, 1: array<string, string>} lines of the summary, then entry => temporary file
     */
    private function files(ArchiveFamily $family, bool $withProofs, string $work, int $offset): array
    {
        if ($family->files === null || ($family->sensitive && ! $withProofs)) {
            return [[], []];
        }
        $lines = [];
        $entries = [];
        $used = [];
        foreach (($family->files)() as $file) {
            $name = self::unique(self::safeName($file->name), $used);
            $error = null;
            try {
                $temporary = $work.'/'.($offset + count($entries));
                if (file_put_contents($temporary, $file->read()) === false) {
                    throw new RuntimeException('Temporary file unavailable.');
                }
                $entries[$family->folder.'/'.$name] = $temporary;
            } catch (Throwable $e) {
                // Its class only: a message could name someone.
                Log::warning('Pièce absente d\'une archive de session', ['family' => $family->key, 'exception' => $e::class]);
                $error = match (true) {
                    $e instanceof PdfRenderingFailed => 'n\'a pas pu être édité',
                    $e instanceof UserFacingHttpException && $file->origin !== ArchiveFile::GENERATED => 'introuvable ou modifié depuis son archivage',
                    default => 'n\'a pas pu être lu',
                };
            }
            $lines[] = ['name' => $name, 'origin' => ArchiveFile::ORIGINS[$file->origin], 'error' => $error];
        }

        return [$lines, $entries];
    }

    /** @param  list<array<string, mixed>>  $families */
    private function summary(TrainingSession $session, User $viewer, array $families): string
    {
        $trainees = Paperwork::sessionTrainees($session->id);
        $names = app(Fiches::class)->personLabels(array_column($trainees, 'person_id'));
        // The realised hours come from the attendance: for who manages it.
        $hours = AttendancePieces::reaches($viewer, $session) ? RealisedHours::forEnrolments(array_column($trainees, 'id')) : null;
        $day = fn (?string $d): ?string => $d === null ? null : CarbonImmutable::parse($d)->format('d/m/Y');

        return view('documents.session-archive', [
            'organisme' => Brand::company()->name ?? '',
            'session' => SessionTitle::of(SessionLookup::many([$session->id])[$session->id]),
            'date' => CarbonImmutable::now('Europe/Paris')->format('d/m/Y à H:i'),
            'trainers' => SessionPieces::trainerNames($session->id),
            'trainees' => array_map(fn (array $t) => [
                'name' => $names[$t['person_id']]['label'] ?? 'Stagiaire',
                'left_on' => $day($t['left_on']),
                'planned' => $hours === null ? null : self::hours($hours[$t['id']]['enrolment_planned_minutes'] ?? null),
                'realised' => $hours === null ? null : self::hours($hours[$t['id']]['realised_minutes'] ?? null),
            ], $trainees),
            'with_hours' => $hours !== null,
            'families' => $families,
            'source' => Indicators::source(),
        ])->render();
    }

    /** « 21 h », « 3 h 30 »; null when unknown. */
    private static function hours(?int $minutes): ?string
    {
        return $minutes === null ? null : intdiv($minutes, 60).' h'.($minutes % 60 === 0 ? '' : sprintf(' %02d', $minutes % 60));
    }

    /** A file name safe in a ZIP: no folder, no control or reserved character. */
    private static function safeName(string $name): string
    {
        $extension = strtolower((string) preg_replace('/[^A-Za-z0-9]+/', '', pathinfo($name, PATHINFO_EXTENSION)));
        $base = trim((string) preg_replace('/[\x00-\x1F\x7F\/\\\\:*?"<>|]+/u', '_', $extension === '' ? $name : mb_substr($name, 0, -mb_strlen($extension) - 1)), ' ._');

        return mb_substr($base === '' ? 'piece' : $base, 0, 150).($extension === '' ? '' : '.'.$extension);
    }

    /** @param  array<string, true>  $used */
    private static function unique(string $name, array &$used): string
    {
        $base = pathinfo($name, PATHINFO_FILENAME);
        $extension = pathinfo($name, PATHINFO_EXTENSION);
        $candidate = $name;
        for ($i = 2; isset($used[mb_strtolower($candidate)]); $i++) {
            $candidate = $base.' ('.$i.')'.($extension === '' ? '' : '.'.$extension);
        }
        $used[mb_strtolower($candidate)] = true;

        return $candidate;
    }
}
