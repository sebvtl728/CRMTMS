<?php

namespace App\Modules\Admissions\Candidatures;

use App\Modules\Admissions\CustomFields\CustomFieldValues;
use App\Modules\Core\CustomFields\CustomFieldDefinition;
use App\Modules\Core\CustomFields\CustomFieldType;
use App\Modules\Core\Identity\Nir;

/**
 * The entry facts of the living candidature of each dossier (Marchés M6b),
 * given to Sessions\Public\EntryFacts: France Travail id, RQTH, and the
 * social security number of a « nir » custom field (the first filled one,
 * 13 characters), and the situation at entry (EntrySituation, answered values). Two queries whatever the number of dossiers.
 */
final class CandidatureEntryFacts
{
    /**
     * @param  list<string>  $dossierIds
     * @return array<string, array{person_id: string, france_travail_id: ?string, rqth: bool, nir: ?string, situation: array<string, string|int|bool>}> dossier id => facts
     */
    public static function forDossiers(array $dossierIds): array
    {
        if ($dossierIds === []) {
            return [];
        }
        $candidatures = Candidature::query()->whereIn('dossier_id', $dossierIds)
            ->get(['id', 'dossier_id', 'person_id', 'france_travail_id', 'rqth', 'custom_values', ...EntrySituation::FIELDS]);
        if ($candidatures->isEmpty()) {
            return [];
        }
        $nirFields = CustomFieldDefinition::query()->where('entity', CustomFieldValues::ENTITY)->where('type', CustomFieldType::Nir)
            ->orderBy('position')->orderBy('created_at')->pluck('id')->map(fn ($id) => (string) $id)->all();

        $out = [];
        foreach ($candidatures as $c) {
            $nir = null;
            foreach ($nirFields as $field) {
                $nir = Nir::parse(is_string($c->custom_values[$field] ?? null) ? $c->custom_values[$field] : null);
                if ($nir !== null) {
                    break;
                }
            }
            $out[(string) $c->dossier_id] = [
                'person_id' => (string) $c->person_id,
                'france_travail_id' => $c->france_travail_id,
                'rqth' => (bool) $c->rqth,
                'nir' => $nir,
                'situation' => array_filter(EntrySituation::of($c), fn ($v) => $v !== null && $v !== ''),
            ];
        }

        return $out;
    }
}
