<?php

namespace App\Modules\Marches\Links;

use App\Modules\Core\Users\User;
use App\Modules\Marches\Commitments\CommitmentFundingLink;
use App\Modules\Marches\Commitments\CommitmentLot;
use App\Modules\Sessions\Public\Billing;
use App\Modules\Sessions\Public\SessionLookup;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Links a funding of the buyer to a lot (one lot per funding, never a
 * refused one): the trainees it covers hold the places of the lot.
 */
final class FundingLinks
{
    public function attach(CommitmentLot $lot, string $fundingId, User $by): CommitmentFundingLink
    {
        $funding = Billing::fundingCoverage([$fundingId])[$fundingId] ?? throw new NotFoundHttpException;
        if (! SessionLookup::canViewDossier($by, $funding['dossier_id'])) {
            throw new NotFoundHttpException;
        }

        return DB::transaction(function () use ($lot, $fundingId, $funding, $by): CommitmentFundingLink {
            $lot = CommitmentLot::query()->with('commitment')->lockForUpdate()->findOrFail($lot->id);
            if ($funding['funder_organisation_id'] !== $lot->commitment->buyer_organisation_id) {
                throw ValidationException::withMessages(['funding_id' => 'Le financeur de ce financement n\'est pas l\'acheteur de l\'engagement.']);
            }
            if ($funding['status'] === 'refused') {
                throw ValidationException::withMessages(['funding_id' => 'Un financement refusé ne se rattache pas.']);
            }
            if (CommitmentFundingLink::query()->where('funding_id', $fundingId)->exists()) {
                throw ValidationException::withMessages(['funding_id' => 'Ce financement est déjà rattaché à un lot.']);
            }

            return CommitmentFundingLink::query()->create(['lot_id' => $lot->id, 'funding_id' => $fundingId, 'created_by' => $by->getKey()]);
        });
    }

    public function detach(string $fundingId, User $by): void
    {
        CommitmentFundingLink::query()->where('funding_id', $fundingId)->get()->each->delete();
    }

    /**
     * The lot of each of these fundings that has one, keyed by funding.
     *
     * @param  list<string>  $fundingIds
     * @return array<string, CommitmentLot>
     */
    public function lotsOf(array $fundingIds): array
    {
        if ($fundingIds === []) {
            return [];
        }
        $links = CommitmentFundingLink::query()->whereIn('funding_id', $fundingIds)->get(['lot_id', 'funding_id']);
        $lots = CommitmentLot::query()->with('commitment')->whereKey($links->pluck('lot_id')->unique()->all())->get()->keyBy('id');

        return $links->filter(fn ($l) => $lots->has($l->lot_id))->mapWithKeys(fn ($l) => [$l->funding_id => $lots[$l->lot_id]])->all();
    }
}
