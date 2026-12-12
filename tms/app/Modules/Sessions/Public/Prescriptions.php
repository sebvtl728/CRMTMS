<?php

namespace App\Modules\Sessions\Public;

use App\Modules\Sessions\Enrolments\Enrolment;

/**
 * Who oriented a trainee (Marchés M5): the module of the candidatures
 * (Admissions) declares the prescription of each dossier; Sessions gives it to
 * the enrolment of the candidate (person of the candidature) only, never to
 * the other trainees of the dossier. Read by Marches and Documents, which
 * never import Admissions.
 */
final class Prescriptions
{
    /**
     * @param  \Closure(list<string>): array<string, array{person_id: string, prescriber_id: string, prescriber_label: string, number: ?string, prescribed_on: ?string}>  $provider  dossier ids => [dossier id => prescription]
     */
    public static function register(\Closure $provider): void
    {
        app()->instance(self::class, $provider);
    }

    /**
     * @param  list<string>  $enrolmentIds
     * @return array<string, array{prescriber_id: string, prescriber_label: string, number: ?string, prescribed_on: ?string}> enrolment id => prescription (oriented trainees only)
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
            $p = $byDossier[(string) $e->dossier_id] ?? null;
            if ($p !== null && $p['person_id'] === $e->person_id) {
                unset($p['person_id']);
                $out[$e->id] = $p;
            }
        }

        return $out;
    }
}
