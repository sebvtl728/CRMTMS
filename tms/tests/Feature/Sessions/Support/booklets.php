<?php

use App\Modules\Sessions\Dossiers\Dossier;
use App\Modules\Sessions\Public\Paperwork;

/**
 * Declares the dossier an alternance one, $apprenticeId its apprentice, as
 * Admissions does (contract of the candidature of the dossier).
 */
function fbAlternance(Dossier $dossier, string $apprenticeId, ?string $trainingId = null): void
{
    Paperwork::registerAlternanceDossiers(fn () => Dossier::query()->whereKey($dossier->id)->select('id')->toBase());
    Paperwork::registerAlternanceApprentices(fn (array $ids): array => in_array($dossier->id, $ids, true) ? [$dossier->id => $apprenticeId] : []);
    Paperwork::registerAlternance(fn (string $id): ?array => $id === $dossier->id ? [
        'contract_type' => 'apprenticeship', 'starts_on' => '2026-09-01', 'ends_on' => '2027-08-31', 'apprentice_person_id' => $apprenticeId,
        'employer_organisation_id' => null, 'tutor_person_id' => null, 'opco_organisation_id' => null, 'rncp_code' => null, 'training_id' => $trainingId,
    ] : null);
}

/**
 * Declares an alternance contract of the dossier from $starts to $ends
 * ($apprenticeId its apprentice, $tutorId its tutor), as Admissions does,
 * the covering contracts included (Paperwork::alternanceCovering). Called
 * again, it replaces the contract (shortened, tutor changed).
 */
function fbContract(Dossier $dossier, string $apprenticeId, string $starts, string $ends, ?string $tutorId = null, ?string $trainingId = null): void
{
    fbAlternance($dossier, $apprenticeId, $trainingId);
    Paperwork::registerAlternance(fn (string $id): ?array => $id === $dossier->id ? [
        'contract_type' => 'apprenticeship', 'starts_on' => $starts, 'ends_on' => $ends, 'apprentice_person_id' => $apprenticeId,
        'employer_organisation_id' => null, 'tutor_person_id' => $tutorId, 'opco_organisation_id' => null, 'rncp_code' => null, 'training_id' => $trainingId,
    ] : null);
    Paperwork::registerAlternanceCovering(fn (string $from, string $to): array => $starts <= $to && $ends >= $from ? [$dossier->id => $apprenticeId] : []);
}
