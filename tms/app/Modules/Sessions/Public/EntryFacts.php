<?php

namespace App\Modules\Sessions\Public;

use App\Modules\Sessions\Enrolments\Enrolment;

/**
 * What the candidature knows of a trainee at entry (Marchés M6b, Région
 * trainee import): France Travail id, RQTH, social security number, and
 * the situation at entry (answered values only, named as the columns of the
 * Région form: France Travail registration, allowances, schooling,
 * certification, last job; list values are Région reference item ids). The
 * module of the candidatures (Admissions) declares it for each dossier;
 * Sessions gives it to the enrolment of the candidate (person of the
 * candidature) only, as Prescriptions. Sensitive: Marches shows the RQTH
 * only to admissions.rqth.view and the NIR only to admissions.sensitive.view.
 */
final class EntryFacts
{
    /**
     * @param  \Closure(list<string>): array<string, array{person_id: string, france_travail_id: ?string, rqth: bool, nir: ?string, situation?: array<string, string|int|bool>}>  $provider  dossier ids => [dossier id => facts]
     */
    public static function register(\Closure $provider): void
    {
        app()->instance(self::class, $provider);
    }

    /**
     * @param  list<string>  $enrolmentIds
     * @return array<string, array{france_travail_id: ?string, rqth: bool, nir: ?string, situation: array<string, string|int|bool>}> enrolment id => facts (candidates only)
     */
    public static function forEnrolments(array $enrolmentIds): array
    {
        $provider = app()->bound(self::class) ? app(self::class) : null;
        if ($enrolmentIds === [] || ! $provider instanceof \Closure) {
            return [];
        }
        $enrolments = Enrolment::query()->whereIn('id', array_values(array_unique($enrolmentIds)))->get(['id', 'dossier_id', 'person_id']);
        $byDossier = $provider($enrolments->pluck('dossier_id')->filter()->unique()->values()->all());

        $out = [];
        foreach ($enrolments as $e) {
            $f = $byDossier[(string) $e->dossier_id] ?? null;
            if ($f !== null && $f['person_id'] === $e->person_id) {
                $out[$e->id] = ['france_travail_id' => $f['france_travail_id'], 'rqth' => $f['rqth'], 'nir' => $f['nir'], 'situation' => $f['situation'] ?? []];
            }
        }

        return $out;
    }
}
