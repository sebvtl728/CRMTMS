<?php

namespace App\Modules\Crm\Partners;

/**
 * GDPR and merges of the partner data: a merged fiche hands over its offers
 * and sales; an anonymised person keeps her sales (amounts are not personal)
 * but loses their free-text notes.
 */
final class PartnerFicheData
{
    public static function merge(string $type, string $keepId, string $dropId): void
    {
        $column = $type === 'organisation' ? 'organisation_id' : 'person_id';
        PartnerSale::withTrashed()->where($column, $dropId)->update([$column => $keepId]);
        if ($type === 'organisation') {
            PartnerOffer::withTrashed()->where('organisation_id', $dropId)->update(['organisation_id' => $keepId]);
        }
    }

    /** @param  list<string>  $personIds */
    public static function anonymise(array $personIds): void
    {
        PartnerSale::withTrashed()->whereIn('person_id', $personIds)->whereNotNull('notes')->update(['notes' => null]);
    }
}
