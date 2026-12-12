<?php

namespace App\Modules\Admissions\Candidatures;

use App\Modules\Crm\Public\Fiches;

/**
 * The prescription of the living candidature of each dossier (Marchés M5),
 * given to Sessions\Public\Prescriptions: two queries whatever the number of
 * dossiers. A candidature without prescriber tells nothing.
 */
final class CandidaturePrescriptions
{
    /**
     * @param  list<string>  $dossierIds
     * @return array<string, array{person_id: string, prescriber_id: string, prescriber_label: string, number: ?string, prescribed_on: ?string}> dossier id => prescription
     */
    public static function forDossiers(array $dossierIds): array
    {
        if ($dossierIds === []) {
            return [];
        }
        $candidatures = Candidature::query()->whereIn('dossier_id', $dossierIds)->whereNotNull('prescriber_organisation_id')
            ->get(['id', 'dossier_id', 'person_id', 'prescriber_organisation_id', 'prescription_number', 'prescribed_on']);
        if ($candidatures->isEmpty()) {
            return [];
        }
        $labels = app(Fiches::class)->organisationLabels($candidatures->pluck('prescriber_organisation_id')->unique()->values()->all());

        $out = [];
        foreach ($candidatures as $c) {
            $out[(string) $c->dossier_id] = [
                'person_id' => $c->person_id,
                'prescriber_id' => (string) $c->prescriber_organisation_id,
                'prescriber_label' => $labels[$c->prescriber_organisation_id]['label'] ?? '-',
                'number' => $c->prescription_number,
                'prescribed_on' => $c->prescribed_on?->toDateString(),
            ];
        }

        return $out;
    }
}
