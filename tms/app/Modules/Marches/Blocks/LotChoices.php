<?php

namespace App\Modules\Marches\Blocks;

use App\Modules\Core\Users\User;
use App\Modules\Marches\Commitments\CommitmentLot;
use App\Modules\Marches\Commitments\CommitmentLotTraining;
use App\Modules\Marches\MarchesVisibility;
use App\Modules\Marches\Permissions;
use Carbon\CarbonImmutable;

/**
 * The lots a user may file things under: lots of commitments not ended
 * (Paris day) within the scope of marches.manage, optionally of these
 * buyers or covering this training (a lot without training covers all).
 */
final class LotChoices
{
    /**
     * @param  list<string>|null  $buyerIds
     * @return list<array{lot_id: string, commitment_id: string, buyer_organisation_id: string, label: string}>
     */
    public static function for(User $user, ?array $buyerIds = null, ?string $trainingId = null): array
    {
        if (! $user->can(Permissions::MANAGE) || $buyerIds === []) {
            return [];
        }
        $commitments = MarchesVisibility::commitments($user, Permissions::MANAGE)
            ->where('ends_on', '>=', CarbonImmutable::now('Europe/Paris')->toDateString())
            ->when($buyerIds !== null, fn ($q) => $q->whereIn('buyer_organisation_id', $buyerIds))
            ->orderBy('title')->get()->keyBy('id');
        $lots = CommitmentLot::query()->whereIn('commitment_id', $commitments->keys()->all())->orderBy('position')->orderBy('number')->get();
        if ($trainingId !== null) {
            $covered = CommitmentLotTraining::query()->whereIn('lot_id', $lots->pluck('id')->all())->get(['lot_id', 'training_id'])->groupBy('lot_id');
            $lots = $lots->filter(fn (CommitmentLot $l) => ! $covered->has($l->id) || $covered[$l->id]->contains('training_id', $trainingId));
        }

        return $lots->sortBy(fn (CommitmentLot $l) => [$commitments[$l->commitment_id]->title, $l->position])
            ->map(fn (CommitmentLot $l) => [
                'lot_id' => $l->id,
                'commitment_id' => $l->commitment_id,
                'buyer_organisation_id' => $commitments[$l->commitment_id]->buyer_organisation_id,
                'label' => self::label($commitments[$l->commitment_id]->title, $commitments[$l->commitment_id]->reference, $l),
            ])->values()->all();
    }

    public static function label(string $title, ?string $reference, CommitmentLot $lot): string
    {
        return $title.($reference === null ? '' : " ({$reference})")." · Lot {$lot->number} : {$lot->title}";
    }
}
