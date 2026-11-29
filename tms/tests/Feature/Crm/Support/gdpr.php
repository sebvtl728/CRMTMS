<?php

use App\Modules\Core\Tenancy\TenantStorage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Every place (table row or stored file) where one of $values still appears,
 * compared without case nor accents.
 *
 * @param  list<string>  $values
 * @return list<string>
 */
function personalTraces(array $values): array
{
    $needles = array_map(fn (string $v) => Str::lower(Str::ascii($v)), $values);
    $found = [];
    $haystack = function (string $where, string $text) use ($needles, &$found): void {
        $text = Str::lower(Str::ascii($text));
        foreach ($needles as $needle) {
            if (str_contains($text, $needle)) {
                $found[] = "{$where}: {$needle}";
            }
        }
    };

    $tables = DB::select("select tablename from pg_tables where schemaname = 'public' and has_table_privilege(format('%I.%I', schemaname, tablename), 'select') order by tablename");
    foreach ($tables as $t) {
        foreach (DB::select('select row_to_json(t)::text as j from '.$t->tablename.' t') as $row) {
            $haystack('table '.$t->tablename, (string) json_encode(json_decode($row->j, true), JSON_UNESCAPED_UNICODE));
        }
    }

    $disk = Storage::disk(TenantStorage::DISK);
    foreach ($disk->allFiles() as $path) {
        $content = (string) $disk->get($path);
        $haystack('file '.$path, mb_convert_encoding($content, 'UTF-8', 'UTF-8, Windows-1252'));
    }

    return $found;
}
