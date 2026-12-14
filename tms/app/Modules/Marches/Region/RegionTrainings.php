<?php

namespace App\Modules\Marches\Region;

use App\Modules\Catalogue\RegionDataTrainings;
use App\Modules\Marches\Commitments\CommitmentLot;
use App\Modules\Marches\Commitments\CommitmentLotTraining;
use App\Modules\Marches\Commitments\PublicCommitment;
use Carbon\CarbonImmutable;

/**
 * The trainings whose information meetings ask the Région data (declared to
 * Catalogue\RegionDataTrainings): those covered by a lot of a commitment
 * exported to the Région and not ended (Paris day); a lot covering no
 * training in particular covers them all. Two queries.
 */
final class RegionTrainings
{
    /** @return list<string>|string training ids, or RegionDataTrainings::ALL */
    public static function declared(): array|string
    {
        $today = CarbonImmutable::now('Europe/Paris')->toDateString();
        $lots = CommitmentLot::query()
            ->whereIn('commitment_id', PublicCommitment::query()->where('region_export', true)->where('ends_on', '>=', $today)->select('id'))
            ->pluck('id')->all();
        if ($lots === []) {
            return [];
        }
        $covered = CommitmentLotTraining::query()->whereIn('lot_id', $lots)->get(['lot_id', 'training_id']);
        if (count(array_unique($covered->pluck('lot_id')->all())) < count($lots)) {
            return RegionDataTrainings::ALL; // a lot without trainings covers any
        }

        return array_values(array_unique($covered->pluck('training_id')->map(fn ($id) => (string) $id)->all()));
    }
}
