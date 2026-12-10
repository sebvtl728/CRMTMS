<?php

namespace App\Modules\Marches\Links;

use App\Exceptions\UserFacingHttpException;
use App\Modules\Core\Users\User;
use App\Modules\Marches\Commitments\CommitmentLot;
use App\Modules\Marches\Commitments\CommitmentSessionLink;
use App\Modules\Marches\Orders\CommitmentOrder;
use App\Modules\Sessions\Public\SessionLookup;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Files a session under a lot (one lot per session, the lot covering its
 * training). Counts no place: the lot is then proposed to the fundings of
 * its trainees (LotProposal).
 */
final class SessionLinks
{
    public function attach(CommitmentLot $lot, string $sessionId, User $by): CommitmentSessionLink
    {
        if (! SessionLookup::canView($by, $sessionId)) {
            throw new NotFoundHttpException;
        }

        return DB::transaction(function () use ($lot, $sessionId, $by): CommitmentSessionLink {
            $lot = CommitmentLot::query()->lockForUpdate()->findOrFail($lot->id);
            $session = SessionLookup::many([$sessionId])[$sessionId] ?? throw new NotFoundHttpException;
            $trainings = $lot->trainingIds();
            if ($trainings !== [] && ! in_array($session['training_id'], $trainings, true)) {
                throw ValidationException::withMessages(['session_id' => 'La formation de cette session n\'est pas couverte par le lot.']);
            }
            $current = CommitmentSessionLink::query()->where('training_session_id', $sessionId)->first();
            if ($current?->lot_id === $lot->id) {
                return $current;
            }
            if ($current !== null) {
                throw ValidationException::withMessages(['session_id' => 'Cette session est déjà rattachée à un lot.']);
            }

            return CommitmentSessionLink::query()->create(['lot_id' => $lot->id, 'training_session_id' => $sessionId, 'created_by' => $by->getKey()]);
        });
    }

    public function detach(string $sessionId, User $by): void
    {
        if (CommitmentOrder::query()->where('training_session_id', $sessionId)->exists()) {
            throw new UserFacingHttpException(409, 'Un bon de commande vise cette session.');
        }
        CommitmentSessionLink::query()->where('training_session_id', $sessionId)->get()->each->delete();
    }

    /**
     * The lot of each of these sessions that has one, keyed by session.
     *
     * @param  list<string>  $sessionIds
     * @return array<string, CommitmentLot>
     */
    public function lotsOf(array $sessionIds): array
    {
        if ($sessionIds === []) {
            return [];
        }
        $links = CommitmentSessionLink::query()->whereIn('training_session_id', $sessionIds)->get(['lot_id', 'training_session_id']);
        $lots = CommitmentLot::query()->whereKey($links->pluck('lot_id')->unique()->all())->get()->keyBy('id');

        return $links->filter(fn ($l) => $lots->has($l->lot_id))->mapWithKeys(fn ($l) => [$l->training_session_id => $lots[$l->lot_id]])->all();
    }
}
