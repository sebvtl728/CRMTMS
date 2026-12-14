<?php

namespace App\Modules\Marches\Region;

use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * The Région's communes reference (postal code, INSEE code, name): a global,
 * read-only table, loaded from the CSV of the Région (CODE_INSEE;NOM_COMMUNE;
 * CODE_POSTAL), whose codes lost their leading zeros.
 */
final class InseeCommunes
{
    private const HEADER = ['CODE_INSEE', 'NOM_COMMUNE', 'CODE_POSTAL'];

    /** Replaces the whole table; returns the number of communes kept. */
    public static function load(string $path, string $connection = 'pgsql_owner'): int
    {
        $handle = is_readable($path) ? fopen($path, 'r') : false;
        if ($handle === false) {
            throw new RuntimeException("Fichier des communes illisible : {$path}");
        }

        try {
            $header = array_map(fn ($v) => trim((string) $v, "\u{FEFF} \t\r\n"), fgetcsv($handle, null, ';', '"', '') ?: []);
            if ($header !== self::HEADER) {
                throw new RuntimeException('En-tête attendu : '.implode(';', self::HEADER).'.');
            }
            $rows = [];
            while (($line = fgetcsv($handle, null, ';', '"', '')) !== false) {
                if (count($line) < 3) {
                    continue;
                }
                $insee = self::code((string) $line[0]);
                $postal = self::code((string) $line[2]);
                $name = mb_strtoupper(trim((string) $line[1]));
                if ($insee === '' || $postal === '' || $name === '') {
                    continue;
                }
                $rows["{$postal}|{$insee}|{$name}"] = ['postal_code' => $postal, 'insee_code' => $insee, 'name' => $name];
            }
        } finally {
            fclose($handle);
        }

        DB::connection($connection)->transaction(function () use ($connection, $rows): void {
            $db = DB::connection($connection);
            $db->table('insee_communes')->delete();
            foreach (array_chunk(array_values($rows), 1000) as $chunk) {
                $db->table('insee_communes')->insert($chunk);
            }
        });

        return count($rows);
    }

    /** @return list<array{insee_code: string, name: string}> */
    public static function communesOf(string $postalCode): array
    {
        return DB::table('insee_communes')->where('postal_code', $postalCode)->orderBy('name')
            ->get(['insee_code', 'name'])
            ->map(fn ($r) => ['insee_code' => (string) $r->insee_code, 'name' => (string) $r->name])->all();
    }

    /** @return list<string> names of the pair, sorted */
    public static function names(string $postalCode, string $inseeCode): array
    {
        return DB::table('insee_communes')->where('postal_code', $postalCode)->where('insee_code', $inseeCode)
            ->orderBy('name')->pluck('name')->map(fn ($n) => (string) $n)->all();
    }

    /**
     * The triplets (postal code, INSEE code, NAME) that exist, in one query.
     *
     * @param  list<array{0: string, 1: string, 2: string}>  $triplets
     * @return array<string, true> keyed « cp|insee|NOM »
     */
    public static function known(array $triplets): array
    {
        if ($triplets === []) {
            return [];
        }
        $query = DB::table('insee_communes')->select('postal_code', 'insee_code', 'name');
        $query->where(function ($q) use ($triplets): void {
            foreach ($triplets as [$postal, $insee, $name]) {
                $q->orWhere(fn ($w) => $w->where('postal_code', $postal)->where('insee_code', $insee)->where('name', $name));
            }
        });
        $known = [];
        foreach ($query->get() as $r) {
            $known["{$r->postal_code}|{$r->insee_code}|{$r->name}"] = true;
        }

        return $known;
    }

    /** « 2001 » → « 02001 » ; « 2A004 » unchanged. */
    private static function code(string $raw): string
    {
        $code = strtoupper(trim($raw));

        return $code === '' ? '' : str_pad($code, 5, '0', STR_PAD_LEFT);
    }
}
