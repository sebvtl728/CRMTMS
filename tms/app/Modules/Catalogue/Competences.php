<?php

namespace App\Modules\Catalogue;

use Illuminate\Validation\ValidationException;

/**
 * Competence grid of a training (apprenticeship booklet, Qualiopi indicator
 * 7): activity types → competences → skills, stored as jsonb on the
 * training and typed as text, one line each: « AT … », « CP … », « - … »
 * (or « • », « * »). Pasted from Word, « ACTIVITE TYPE 1 : … » and
 * « COMPETENCE 1 : … » are read too, and a line without prefix after a
 * competence is a skill. Blank lines are ignored.
 *
 * @phpstan-type Grid list<array{title: string, competences: list<array{title: string, skills: list<string>}>}>
 */
final class Competences
{
    public const MAX_LINES = 3000;

    public const MAX_LINE = 500;

    /** « Activité type 1 : … », « Compétence professionnelle n° 2 - … »: the number is dropped. */
    private const LONG_AT = '/^activit[ée]s?[\s-]*types?\s*(?:n\s*°\s*)?\d*\s*[:.\-–—]\s*(.+)$/iu';

    private const LONG_CP = '/^comp[ée]tences?(?:\s+professionnelles?)?\s*(?:n\s*°\s*)?\d*\s*[:.\-–—]\s*(.+)$/iu';

    /**
     * The grid of $text, null when empty; ValidationException (key
     * competences_text, French message with the line number) when malformed.
     *
     * @return Grid|null
     */
    public static function parse(string $text): ?array
    {
        return self::read($text)['grid'];
    }

    /**
     * What parse() reads, and the skills typed twice in a competence.
     *
     * @return array{activities: int, competences: int, skills: int, duplicates: list<array{line: int, first: int, text: string}>}
     */
    public static function preview(string $text): array
    {
        ['grid' => $grid, 'duplicates' => $duplicates] = self::read($text);
        $competences = array_merge([], ...array_column($grid ?? [], 'competences'));

        return ['activities' => count($grid ?? []), 'competences' => count($competences),
            'skills' => array_sum(array_map(fn (array $cp) => count($cp['skills']), $competences)), 'duplicates' => $duplicates];
    }

    /** @return array{grid: Grid|null, duplicates: list<array{line: int, first: int, text: string}>} */
    private static function read(string $text): array
    {
        $grid = [];
        $duplicates = [];
        // Skills of the current competence => the line they were first typed on.
        $seen = [];
        $lines = preg_split('/\R/u', $text) ?: [];
        if (count($lines) > self::MAX_LINES) {
            self::fail('La grille dépasse '.self::MAX_LINES.' lignes.');
        }

        foreach ($lines as $i => $raw) {
            $line = trim((string) preg_replace('/[\x{00A0}\t]+/u', ' ', $raw));
            if ($line === '') {
                continue;
            }
            $n = $i + 1;
            if (mb_strlen($line) > self::MAX_LINE) {
                self::fail("Ligne {$n} : la ligne dépasse ".self::MAX_LINE.' caractères.');
            }

            if (preg_match('/^AT\b\s*[:.\-–]?\s*(.+)$/u', $line, $m) === 1 || preg_match(self::LONG_AT, $line, $m) === 1) {
                $grid[] = ['title' => trim($m[1]), 'competences' => []];
            } elseif (preg_match('/^CP\b\s*[:.\-–]?\s*(.+)$/u', $line, $m) === 1 || preg_match(self::LONG_CP, $line, $m) === 1) {
                if ($grid === []) {
                    self::fail("Ligne {$n} : une compétence (CP) doit suivre une activité type (AT).");
                }
                $grid[array_key_last($grid)]['competences'][] = ['title' => trim($m[1]), 'skills' => []];
                $seen = [];
            } elseif (preg_match('/^[-•*–]\s*(.+)$/u', $line, $m) === 1 || ($grid !== [] && $grid[array_key_last($grid)]['competences'] !== [])) {
                $at = $grid === [] ? null : array_key_last($grid);
                $skill = trim($m[1] ?? $line);
                if ($at === null || $grid[$at]['competences'] === []) {
                    self::fail("Ligne {$n} : un savoir-faire (-) doit suivre une compétence (CP).");
                }
                $cp = array_key_last($grid[$at]['competences']);
                $grid[$at]['competences'][$cp]['skills'][] = $skill;
                $same = mb_strtolower($skill);
                if (isset($seen[$same])) {
                    $duplicates[] = ['line' => $n, 'first' => $seen[$same], 'text' => $skill];
                }
                $seen[$same] ??= $n;
            } else {
                self::fail("Ligne {$n} : commencez la ligne par AT, CP ou un tiret.");
            }
        }

        return ['grid' => $grid === [] ? null : $grid, 'duplicates' => $duplicates];
    }

    /**
     * @param  Grid|null  $grid
     */
    public static function toText(?array $grid): string
    {
        $lines = [];
        foreach ($grid ?? [] as $at) {
            $lines[] = 'AT '.$at['title'];
            foreach ($at['competences'] as $cp) {
                $lines[] = 'CP '.$cp['title'];
                foreach ($cp['skills'] as $skill) {
                    $lines[] = '- '.$skill;
                }
            }
        }

        return implode("\n", $lines);
    }

    /**
     * Number of competences of the grid.
     *
     * @param  Grid|null  $grid
     */
    public static function count(?array $grid): int
    {
        return array_sum(array_map(fn (array $at) => count($at['competences']), $grid ?? []));
    }

    private static function fail(string $message): never
    {
        throw ValidationException::withMessages(['competences_text' => $message]);
    }
}
