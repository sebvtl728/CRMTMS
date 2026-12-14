<?php

namespace App\Modules\Marches\Blocks;

use App\Modules\Core\Users\User;
use App\Modules\Marches\MarchesVisibility;
use App\Modules\Marches\Permissions;
use App\Modules\Marches\Region\RegionLines;
use App\Modules\Sessions\Public\SessionLookup;

/**
 * « Fiche Région » on a dossier (Marchés M6b): each trainee of a Région lot
 * with the state of her form, and a button opening it. Shown to whoever may
 * read the form (RegionAccess): sessions.dossiers.update on the dossier, or
 * marches.view on the commitment. Fixed number of queries.
 */
final class RegionDossierBlock
{
    /** @return array{title: string, empty: string, rows: list<array<string, mixed>>, component: string, props: array<string, mixed>}|null */
    public static function for(string $dossierId, User $viewer): ?array
    {
        $lines = RegionLines::forDossier($dossierId);
        if ($lines === []) {
            return null;
        }
        $onDossier = SessionLookup::canUpdateDossier($viewer, $dossierId);
        $commitmentIds = array_values(array_unique(array_column($lines, 'commitment_id')));
        $readable = $onDossier ? $commitmentIds : MarchesVisibility::commitments($viewer, Permissions::VIEW)->whereKey($commitmentIds)->pluck('id')->map(fn ($id) => (string) $id)->all();
        $lines = array_values(array_filter($lines, fn (array $l) => in_array($l['commitment_id'], $readable, true)));
        if ($lines === []) {
            return null;
        }
        $writable = $onDossier || MarchesVisibility::commitments($viewer, Permissions::MANAGE)->whereKey($commitmentIds)->exists();

        return [
            'title' => 'Fiche Région',
            'empty' => '',
            'rows' => [],
            'component' => 'marches.region',
            'props' => [
                'dossier_id' => $dossierId,
                'enrolments' => array_map(fn (array $l) => [
                    'enrolment_id' => $l['enrolment_id'],
                    'name' => $l['name'],
                    'complete' => $l['complete'],
                    'missing' => count($l['errors']),
                ], $lines),
                'can_update' => $writable,
            ],
        ];
    }
}
