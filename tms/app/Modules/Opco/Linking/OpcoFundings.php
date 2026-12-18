<?php

namespace App\Modules\Opco\Linking;

use App\Modules\Opco\Models\OpcoDossier;

/**
 * What the links to OPCO dossiers mean for the other modules: a linked
 * funding is invoiced by instalments (out of the ordinary billing) and
 * keeps its funder.
 */
final class OpcoFundings
{
    /**
     * @param  list<string>  $fundingIds
     * @return array<string, string> funding id => mention
     */
    public static function invoicedElsewhere(array $fundingIds): array
    {
        if ($fundingIds === []) {
            return [];
        }

        return OpcoDossier::query()->whereIn('funding_id', $fundingIds)->get(['funding_id', 'numero_externe', 'numero_interne'])
            ->mapWithKeys(fn (OpcoDossier $d) => [(string) $d->funding_id => 'Facturé par échéances OPCO (dossier n° '.($d->numero_externe ?? $d->numero_interne).')'])
            ->all();
    }

    public static function funderLocked(string $fundingId): ?string
    {
        $d = OpcoDossier::query()->where('funding_id', $fundingId)->first(['numero_externe', 'numero_interne']);

        return $d === null ? null : 'Ce financement est relié au dossier OPCO n° '.($d->numero_externe ?? $d->numero_interne).' : déliez-le avant de changer son financeur.';
    }
}
