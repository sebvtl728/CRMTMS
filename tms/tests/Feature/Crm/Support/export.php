<?php

use Illuminate\Testing\TestResponse;
use OpenSpout\Reader\XLSX\Reader;

/**
 * Rows of the xlsx a streamed response carries (first sheet), as arrays of strings.
 *
 * @return list<list<string>>
 */
function exRows(TestResponse $response): array
{
    $path = tempnam(sys_get_temp_dir(), 'xlsx').'.xlsx';
    file_put_contents($path, $response->streamedContent());
    $reader = new Reader;
    $reader->open($path);
    $rows = [];
    foreach ($reader->getSheetIterator() as $sheet) {
        foreach ($sheet->getRowIterator() as $row) {
            $rows[] = array_map(fn ($v) => $v instanceof DateTimeInterface ? $v->format('d/m/Y') : (string) $v, $row->toArray());
        }
        break;
    }
    $reader->close();
    unlink($path);

    return $rows;
}
