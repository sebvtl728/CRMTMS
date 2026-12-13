<?php

namespace App\Modules\Sessions\Public;

use App\Modules\Sessions\Dossiers\Dossier;
use App\Modules\Sessions\Dossiers\DossierLine;
use Illuminate\Support\Str;

/**
 * The DAS of dossiers and of dossier lines, for the modules that sum what
 * they hold by DAS (Finance: the invoiced revenue). Trashed dossiers
 * included (their invoices stay counted); one query per kind of id.
 */
final class DossierDas
{
    /**
     * DAS of each dossier line (its own, else its dossier's) and of each
     * dossier; unknown ids are left out, a dossier without DAS is null.
     *
     * @param  list<string>  $dossierIds
     * @param  list<string>  $lineIds
     * @return array{by_dossier: array<string, string|null>, by_line: array<string, string|null>}
     */
    public static function of(array $dossierIds, array $lineIds): array
    {
        $uuids = fn (array $ids) => array_values(array_unique(array_filter($ids, fn ($id) => is_string($id) && Str::isUuid($id))));
        $dossierIds = $uuids($dossierIds);
        $lineIds = $uuids($lineIds);

        $dossiers = $dossierIds === [] ? [] : Dossier::withTrashed()->whereKey($dossierIds)->pluck('das_id', 'id')
            ->map(fn ($das) => $das === null ? null : (string) $das)->all();

        $lines = [];
        if ($lineIds !== []) {
            $rows = DossierLine::query()->whereKey($lineIds)
                ->join((new Dossier)->getTable().' as d', 'd.id', '=', (new DossierLine)->getTable().'.dossier_id')
                ->toBase()->selectRaw('dossier_lines.id, coalesce(dossier_lines.das_id, d.das_id) as das')->get();
            foreach ($rows as $row) {
                $lines[(string) $row->id] = $row->das === null ? null : (string) $row->das;
            }
        }

        return ['by_dossier' => $dossiers, 'by_line' => $lines];
    }
}
