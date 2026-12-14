<?php

namespace App\Modules\Marches\Blocks;

use App\Modules\Core\References\ReferenceItem;
use App\Modules\Core\Users\User;
use App\Modules\Crm\Public\Fiches;
use App\Modules\Marches\Permissions;
use App\Modules\Marches\Region\PrescriberCodes;

/**
 * « Région » on the fiche of an organisation that orients trainees (a type
 * flagged prescriber) or already has a code: its Région prescriber code,
 * and the page editing it (marches.manage).
 */
final class PrescriberCodeBlock
{
    /** @return array{title: string, empty: string, rows: list<array<string, mixed>>, action: array{label: string, href: string}|null}|null */
    public static function for(string $organisationId, User $viewer): ?array
    {
        if (! $viewer->can(Permissions::VIEW)) {
            return null;
        }
        $code = app(PrescriberCodes::class)->forOrganisations([$organisationId])[$organisationId] ?? null;
        $facts = app(Fiches::class)->prescriberFacts([$organisationId])[$organisationId] ?? null;
        if ($facts === null || ($code === null && ! $facts['prescriber'])) {
            return null;
        }
        $rows = [];
        if ($code !== null) {
            $type = ReferenceItem::withTrashed()->find($code['prescriber_type_id']);
            $rows[] = [
                'id' => $organisationId,
                'title' => implode(' · ', array_filter([$type?->label, $code['department'], $code['region_key'] === null ? null : 'clé '.$code['region_key']])),
                'subtitle' => 'Code prescripteur Région',
            ];
        }

        return [
            'title' => 'Région',
            'empty' => 'Pas encore de code prescripteur Région.',
            'rows' => $rows,
            'action' => $viewer->can(Permissions::MANAGE) ? ['label' => 'Code prescripteur Région', 'href' => "/marches/prescribers/{$organisationId}"] : null,
        ];
    }
}
