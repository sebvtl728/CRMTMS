<?php

namespace App\Modules\Marches\Blocks;

use App\Modules\Core\Users\User;
use App\Modules\Marches\Links\SessionLinks;
use App\Modules\Marches\MarchesVisibility;
use App\Modules\Marches\Permissions;
use App\Modules\Marches\Places\PlaceCounts;
use App\Modules\Sessions\Public\SessionLookup;

/**
 * « Marché public » on the page of a session: the lot it is filed under and
 * its places, or the lots it could be filed under (marches.manage).
 */
final class SessionCommitmentBlock
{
    /** @return array{title: string, component: string, props: array<string, mixed>}|null */
    public static function for(string $sessionId, User $viewer): ?array
    {
        if (! $viewer->can(Permissions::VIEW)) {
            return null;
        }
        $session = SessionLookup::many([$sessionId])[$sessionId] ?? null;
        if ($session === null) {
            return null;
        }
        $lot = app(SessionLinks::class)->lotsOf([$sessionId])[$sessionId] ?? null;
        $linked = null;
        if ($lot !== null) {
            $commitment = $lot->commitment()->first();
            $visible = $commitment !== null && MarchesVisibility::allows($viewer, Permissions::VIEW, $commitment);
            $linked = [
                'lot_id' => $lot->id,
                'commitment_id' => $lot->commitment_id,
                'commitment_title' => $visible ? $commitment->title : 'Marché hors de votre périmètre',
                'label' => $visible ? LotChoices::label($commitment->title, $commitment->reference, $lot) : null,
                'counts' => PlaceCounts::forLots([$lot->id])[$lot->id],
                'unfunded' => PlaceCounts::unfundedInSessions([$lot->id])[$lot->id][$sessionId] ?? 0,
                'can_open' => $visible,
                'can_detach' => $visible && MarchesVisibility::allows($viewer, Permissions::MANAGE, $commitment),
            ];
        }
        $choices = $linked === null ? LotChoices::for($viewer, null, $session['training_id']) : [];
        if ($linked === null && $choices === []) {
            return null;
        }

        return [
            'title' => 'Marché public',
            'component' => 'marches.session',
            'props' => [
                'session_id' => $sessionId,
                'linked' => $linked,
                'choices' => $choices,
                'can_manage' => $viewer->can(Permissions::MANAGE),
            ],
        ];
    }
}
