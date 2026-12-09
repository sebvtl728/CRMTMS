<?php

namespace App\Modules\Admissions\InfoMeetings\IdScan;

use Carbon\CarbonImmutable;

/**
 * Reads the identity of the machine-readable zone of an identity document,
 * from the lines an OCR found on a photo (in reading order, noise included):
 * passport (TD3, 2 × 44), identity card or residence permit (TD1, 3 × 30;
 * TD2, 2 × 36) and the former French identity card (2 × 36). The birth date
 * must pass its check digit, or nothing is read. The zone has no accents:
 * names come back « Title Case » without them.
 */
final class MrzReader
{
    /** OCR confusions of letters for digits, in the numeric fields. */
    private const TO_DIGIT = ['O' => '0', 'Q' => '0', 'D' => '0', 'I' => '1', 'L' => '1', 'Z' => '2', 'S' => '5', 'G' => '6', 'B' => '8'];

    /** OCR confusions of digits for letters, in the names. */
    private const TO_LETTER = ['0' => 'O', '1' => 'I', '2' => 'Z', '5' => 'S', '6' => 'G', '8' => 'B'];

    /**
     * @param  list<string>  $lines
     * @return array{civility: ?string, first_name: string, last_name: string, birth_date: string}|null
     */
    public static function read(array $lines, CarbonImmutable $today): ?array
    {
        $lines = array_values(array_filter(array_map(self::clean(...), $lines), fn (string $l) => strlen($l) >= 26));
        $count = count($lines);

        for ($i = 0; $i < $count; $i++) {
            $one = $lines[$i];
            $two = $lines[$i + 1] ?? null;
            $three = $lines[$i + 2] ?? null;
            if ($two === null) {
                break;
            }
            // The OCR sometimes loses the first character of the zone.
            if (str_starts_with($one, 'DFRA')) {
                $one = 'I'.$one;
            }
            if ($three !== null && strlen($one) <= 33) {
                foreach (self::aligned($two, 30) as $middle) {
                    if (($found = self::td1(self::fit($one, 30), $middle, self::fit($three, 30), $today)) !== null) {
                        return $found;
                    }
                }
            }
            if (str_starts_with($one, 'P') || strlen($one) >= 40) {
                $one = str_starts_with($one, 'P') ? $one : 'P'.$one;
                foreach (self::aligned($two, 44) as $second) {
                    if (($found = self::td3(self::fit($one, 44), $second, $today)) !== null) {
                        return $found;
                    }
                }
            }
            if (strlen($one) >= 33 && strlen($one) <= 39) {
                foreach (self::aligned($two, 36) as $second) {
                    $found = (str_starts_with($one, 'IDFRA') ? self::french(self::fit($one, 36), $second, $today) : null)
                        ?? self::td2(self::fit($one, 36), $second, $today);
                    if ($found !== null) {
                        return $found;
                    }
                }
            }
        }

        return null;
    }

    /** @return array{civility: ?string, first_name: string, last_name: string, birth_date: string}|null */
    private static function td3(string $one, string $two, CarbonImmutable $today): ?array
    {
        return self::identity(substr($one, 5), substr($two, 13, 7), $two[20], $today);
    }

    /** @return array{civility: ?string, first_name: string, last_name: string, birth_date: string}|null */
    private static function td2(string $one, string $two, CarbonImmutable $today): ?array
    {
        return self::identity(substr($one, 5), substr($two, 13, 7), $two[20], $today);
    }

    /** @return array{civility: ?string, first_name: string, last_name: string, birth_date: string}|null */
    private static function td1(string $one, string $two, string $three, CarbonImmutable $today): ?array
    {
        return self::identity($three, substr($two, 0, 7), $two[7], $today);
    }

    /**
     * Former French card: surname on line 1 (25), given names on line 2 (14,
     * « << » between names, « < » for a hyphen): the first given name only.
     *
     * @return array{civility: ?string, first_name: string, last_name: string, birth_date: string}|null
     */
    private static function french(string $one, string $two, CarbonImmutable $today): ?array
    {
        $given = explode('<<', trim(self::letters(substr($two, 13, 14)), '<'))[0];
        $read = self::identity(substr($one, 5, 25).'<<'.$given, substr($two, 27, 7), $two[34], $today);

        return $read === null ? null : [...$read, 'first_name' => self::title(str_replace('<', '-', $given))];
    }

    /**
     * « SURNAME<<GIVEN<NAMES » + birth « YYMMDD » and its check digit + sex.
     *
     * @return array{civility: ?string, first_name: string, last_name: string, birth_date: string}|null
     */
    private static function identity(string $names, string $birth, string $sex, CarbonImmutable $today): ?array
    {
        $birth = strtr($birth, self::TO_DIGIT);
        if (preg_match('/^\d{7}$/', $birth) !== 1 || self::check(substr($birth, 0, 6)) !== (int) $birth[6]) {
            return null;
        }
        $year = (int) substr($birth, 0, 2);
        $century = $year > (int) $today->format('y') ? 1900 : 2000;
        [$y, $m, $d] = [$century + $year, (int) substr($birth, 2, 2), (int) substr($birth, 4, 2)];
        if (! checkdate($m, $d, $y)) {
            return null;
        }
        $date = CarbonImmutable::create($y, $m, $d);

        // Fillers at the end, some read as « K » or « L » by the OCR.
        $names = preg_replace('/<[<KL]*$/', '', self::letters($names)) ?? '';
        [$last, $first] = array_pad(explode('<<', $names, 2), 2, '');
        // Given names end at the fillers: what the OCR read after them is noise.
        $first = explode('<<', trim($first, '<'))[0];
        $last = self::title(str_replace('<', ' ', $last));
        $first = self::title(str_replace('<', ' ', trim($first, '<')));
        if ($last === '' || $first === '') {
            return null;
        }

        return [
            'civility' => match ($sex) {
                'F' => 'Mme',
                'M' => 'M.',
                default => null,
            },
            'first_name' => $first,
            'last_name' => $last,
            'birth_date' => $date->toDateString(),
        ];
    }

    /** ICAO 9303 check digit (weights 7, 3, 1; « < » = 0, A = 10 … Z = 35). */
    private static function check(string $value): int
    {
        $sum = 0;
        foreach (str_split($value) as $i => $c) {
            $n = ctype_digit($c) ? (int) $c : (ctype_upper($c) ? ord($c) - 55 : 0);
            $sum += $n * [7, 3, 1][$i % 3];
        }

        return $sum % 10;
    }

    private static function clean(string $line): string
    {
        $line = strtoupper(str_replace(['«', '‹', ' ', "\t"], ['<', '<', '', ''], $line));

        return preg_match('/^[A-Z0-9<]+$/', $line) === 1 ? $line : '';
    }

    /**
     * To the format's length: a « < » the OCR read as « <K » made the line too
     * long (one K dropped per extra character), dropped fillers are padded.
     */
    private static function fit(string $line, int $length): string
    {
        while (strlen($line) > $length && ($at = strpos($line, '<K')) !== false) {
            $line = substr_replace($line, '', $at + 1, 1);
        }

        return substr(str_pad($line, $length, '<'), 0, $length);
    }

    /**
     * A line of fixed fields as read, fitted to its length, then, when the OCR
     * lost characters, aligned on its end (the first characters went missing).
     *
     * @return list<string>
     */
    private static function aligned(string $line, int $length): array
    {
        $fitted = self::fit($line, $length);

        return strlen($line) < $length ? [$fitted, str_pad($line, $length, '<', STR_PAD_LEFT)] : [$fitted];
    }

    private static function letters(string $value): string
    {
        return strtr($value, self::TO_LETTER);
    }

    private static function title(string $value): string
    {
        return trim(mb_convert_case(strtolower(preg_replace('/\s+/', ' ', $value) ?? ''), MB_CASE_TITLE));
    }
}
