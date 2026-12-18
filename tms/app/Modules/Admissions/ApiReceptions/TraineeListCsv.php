<?php

namespace App\Modules\Admissions\ApiReceptions;

use App\Modules\Api\Public\ApiError;
use Illuminate\Support\Str;

/**
 * A trainee list sent as CSV: « ; » separator, UTF-8 (BOM removed; a file
 * saved by Excel in Windows-1252 is converted), CRLF tolerated, blank lines
 * skipped, headers normalised (« Prénom » → prenom, « E-mail » → email).
 * Each row carries « _line », its line number in the file (header = 1).
 */
final class TraineeListCsv
{
    public const MAX_ROWS = 200;

    /** Header variants → field of ReceptionPayload. */
    private const ALIASES = [
        'e_mail' => 'email', 'mail' => 'email', 'courriel' => 'email', 'adresse_e_mail' => 'email',
        'portable' => 'telephone', 'mobile' => 'telephone', 'tel' => 'telephone',
        'date_de_naissance' => 'date_naissance', 'naissance' => 'date_naissance',
        'cp' => 'code_postal', 'ref' => 'reference',
    ];

    /** @return list<array<string, string>> */
    public static function parse(string $body): array
    {
        if (! mb_check_encoding($body, 'UTF-8')) {
            $body = mb_convert_encoding($body, 'UTF-8', 'Windows-1252');
        }
        $body = str_replace(["\r\n", "\r"], "\n", preg_replace('/^\x{FEFF}/u', '', $body) ?? $body);
        $stream = fopen('php://temp', 'r+');
        if ($stream === false) {
            return [];
        }
        fwrite($stream, $body);
        rewind($stream);

        $headers = null;
        $rows = [];
        $line = 0;
        while (($cells = fgetcsv($stream, null, ';', '"', '')) !== false) {
            $line++;
            $cells = array_map(fn ($c) => trim((string) $c), $cells);
            if (implode('', $cells) === '') {
                continue;
            }
            if ($headers === null) {
                $headers = array_map(self::header(...), $cells);

                continue;
            }
            $row = ['_line' => (string) $line];
            foreach ($headers as $i => $key) {
                // The first non-empty column of a name wins (a file with « Mail » and « E-mail »).
                if ($key !== '' && ($row[$key] ?? '') === '') {
                    $row[$key] = $cells[$i] ?? '';
                }
            }
            $rows[] = $row;
            if (count($rows) > self::MAX_ROWS) {
                fclose($stream);

                throw ApiError::of(422, 'trop_de_lignes', 'Au plus '.self::MAX_ROWS.' stagiaires par envoi.');
            }
        }
        fclose($stream);

        return $rows;
    }

    private static function header(string $cell): string
    {
        $key = trim((string) preg_replace('/[^a-z0-9]+/', '_', Str::lower(Str::ascii($cell))), '_');

        return self::ALIASES[$key] ?? $key;
    }
}
