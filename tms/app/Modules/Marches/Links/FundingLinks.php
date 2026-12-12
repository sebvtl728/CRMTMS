<?php

namespace App\Modules\Marches\Links;

use App\Modules\Marches\Billing\BillingLocks;
use App\Exceptions\UserFacingHttpException;
use App\Modules\Core\Users\User;
use App\Modules\Marches\Commitments\CommitmentFundingLink;
use App\Modules\Marches\Commitments\CommitmentLot;
use App\Modules\Marches\MarchesVisibility;
use App\Modules\Marches\Permissions;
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

    /**
     * Links every funding of the dossier by the buyer of $lot (refused ones
     * aside) to it, replacing their previous lot; $lot null detaches every
     * funding of the dossier. One transaction.
     */
    public function setDossierLot(string $dossierId, ?CommitmentLot $lot, User $by): void
    {
        if (! SessionLookup::canViewDossier($by, $dossierId)) {
            throw new NotFoundHttpException;
        }
        $fundings = Billing::fundingsOfDossier($dossierId);

        DB::transaction(function () use ($fundings, $lot, $by): void {
            if ($lot === null) {
                $this->ensureManageable(array_column($fundings, 'id'), $by);
                BillingLocks::ensureFundingsFree(array_column($fundings, 'id'));
                CommitmentFundingLink::query()->whereIn('funding_id', array_column($fundings, 'id'))->get()->each->delete();

                return;
            }
            $buyer = $lot->commitment()->value('buyer_organisation_id');
            $mine = array_values(array_filter($fundings, fn (array $f) => $f['funder_organisation_id'] === $buyer && $f['status'] !== 'refused'));
            if ($mine === []) {
                throw ValidationException::withMessages(['lot_id' => 'Ajoutez d\'abord au dossier un financement de l\'acheteur de ce marché.']);
            }
            $this->ensureManageable(array_column($mine, 'id'), $by);
            // Moving to another lot is detaching from the current one.
            $moving = CommitmentFundingLink::query()->whereIn('funding_id', array_column($mine, 'id'))->where('lot_id', '<>', $lot->id)->pluck('funding_id')->all();
            BillingLocks::ensureFundingsFree($moving);
            foreach ($mine as $funding) {
                CommitmentFundingLink::query()->where('funding_id', $funding['id'])->get()->each->delete();
                $this->attach($lot, $funding['id'], $by);
            }
        });
    }

    /**
     * The links of these fundings belong to commitments within the user's
     * scope of marches.manage, else 403 (nothing is detached).
     *
     * @param  list<string>  $fundingIds
     */
    private function ensureManageable(array $fundingIds, User $by): void
    {
        foreach ($this->lotsOf($fundingIds) as $current) {
            if ($current->commitment === null || ! MarchesVisibility::allows($by, Permissions::MANAGE, $current->commitment)) {
                throw new UserFacingHttpException(403, 'Ce dossier est rattaché à un marché hors de votre périmètre.');
            }
        }
    }

    public function detach(string $fundingId, User $by): void
    {
        DB::transaction(function () use ($fundingId): void {
            BillingLocks::ensureFundingsFree([$fundingId]);
            CommitmentFundingLink::query()->where('funding_id', $fundingId)->get()->each->delete();
        });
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
