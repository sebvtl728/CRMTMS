<?php

namespace App\Modules\Marches\Links;

use App\Exceptions\UserFacingHttpException;
use App\Modules\Core\Users\User;
use App\Modules\Marches\Billing\BillingLocks;
use App\Modules\Marches\Commitments\CommitmentLot;
use App\Modules\Marches\Commitments\CommitmentSessionLink;
use App\Modules\Marches\Commitments\PublicCommitment;
use App\Modules\Marches\Orders\OrderSessions;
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
            // A « session » lot bills the whole dossiers: never on top of dossier invoices still standing.
            if ($lot->unit() === 'session' && BillingLocks::sessionDossiersInvoiced($sessionId)) {
                throw ValidationException::withMessages(['session_id' => BillingLocks::DOSSIERS_INVOICED]);
            }

            return CommitmentSessionLink::query()->create(['lot_id' => $lot->id, 'training_session_id' => $sessionId, 'created_by' => $by->getKey()]);
        });
    }

    public function detach(string $sessionId, User $by): void
    {
        if (OrderSessions::targeted($sessionId)) {
            throw new UserFacingHttpException(409, 'Un bon de commande vise cette session.');
        }
        DB::transaction(function () use ($sessionId): void {
            $links = CommitmentSessionLink::query()->where('training_session_id', $sessionId)->get();
            foreach ($links as $link) {
                $lot = CommitmentLot::query()->findOrFail($link->lot_id);
                // Same lock as the billing: a session whose flat price or fee is invoiced keeps its lot.
                PublicCommitment::query()->lockForUpdate()->findOrFail($lot->commitment_id);
                if ($lot->unit() === 'session' && BillingLocks::sessionsInvoiced($lot->commitment_id, $lot->id, [$sessionId])) {
                    throw new UserFacingHttpException(409, BillingLocks::SESSION_LINK_INVOICED);
                }
            }
            $links->each->delete();
        });
    }

    /**
     * The Région action number of a session filed under a lot of
     * $commitment (Marchés M6b): trimmed, empty is none. Another session: 404.
     */
    public function setRegionActionNumber(PublicCommitment $commitment, string $sessionId, ?string $number, User $by): CommitmentSessionLink
    {
        $link = CommitmentSessionLink::query()->where('training_session_id', $sessionId)
            ->whereIn('lot_id', $commitment->lots()->select('id'))->first() ?? throw new NotFoundHttpException;
        $number = trim((string) $number);
        if (mb_strlen($number) > 50) {
            throw ValidationException::withMessages(['region_action_number' => 'Le n° d\'action Région ne dépasse pas 50 caractères.']);
        }
        $link->update(['region_action_number' => $number === '' ? null : $number]);

        return $link;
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
