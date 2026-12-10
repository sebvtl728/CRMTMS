<?php

namespace App\Modules\Marches\Blocks;

use App\Modules\Core\Users\User;
use App\Modules\Marches\Commitments\PublicCommitment;
use App\Modules\Marches\MarchesVisibility;
use App\Modules\Marches\Permissions;
use App\Modules\Marches\Places\PlaceCounts;
use Carbon\CarbonImmutable;

/** « Marchés publics » on the fiche of a funder: the commitments it is the buyer of, with their places. */
final class FunderCommitmentsBlock
{
    /** @return array{title: string, empty: string, rows: list<array<string, mixed>>}|null */
    public static function for(string $organisationId, User $viewer): ?array
    {
        if (! $viewer->can(Permissions::VIEW)) {
            return null;
        }
        $commitments = MarchesVisibility::commitments($viewer, Permissions::VIEW)->where('buyer_organisation_id', $organisationId)
            ->orderByDesc('starts_on')->orderBy('title')->limit(100)->get();
        if ($commitments->isEmpty()) {
            return null;
        }
        $places = PlaceCounts::forCommitments($commitments->pluck('id')->all());
        $today = CarbonImmutable::now('Europe/Paris');

        return [
            'title' => 'Marchés publics',
            'empty' => 'Aucun engagement.',
            'rows' => $commitments->map(fn (PublicCommitment $c) => [
                'id' => $c->id,
                'title' => $c->title,
                'subtitle' => trim(($c->reference === null ? '' : "N° {$c->reference} · ").$c->starts_on->format('d/m/Y').' au '.$c->ends_on->format('d/m/Y')),
                'meta' => $places[$c->id]['bought'] === null
                    ? "{$places[$c->id]['entered']} entrées"
                    : "{$places[$c->id]['entered']} / {$places[$c->id]['bought']} places",
                'badge' => $c->state($today)->label(),
                'href' => route('marches.show', $c->id, false),
            ])->values()->all(),
        ];
    }
}
