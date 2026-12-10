<?php

namespace App\Modules\Sessions\Trainers;

use App\Exceptions\UserFacingHttpException;
use App\Modules\Core\Access\AccessScope;
use App\Modules\Core\Access\Scopes;
use App\Modules\Core\Users\User;
use App\Modules\Crm\Public\UserDas;
use App\Modules\Sessions\Permissions;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Validation of the unavailabilities a trainer enters in « Mon planning »
 * (2026-12-10): sessions.trainers.validate_unavailabilities and its scope.
 *
 *  - « Tout l'organisme » (all, or no row): every trainer;
 *  - « Ses DAS » (das): trainers attached to one of the DAS he follows (one
 *    validator of any of them is enough; a trainer without DAS is left to
 *    the validators of the whole organisme);
 *  - « Ses fiches » (own): trainers he created.
 *
 * Never the unavailabilities of the trainer linked to the validator. The
 * first decision stands: a decided one answers 409.
 */
final class UnavailabilityApprovals
{
    public const ALREADY = 'Cette indisponibilité a déjà été traitée.';

    /**
     * The unavailabilities the user may decide (any status).
     *
     * @return Builder<TrainerUnavailability>
     */
    public static function reachable(User $user): Builder
    {
        $trainers = Trainer::query()->where(fn (Builder $q) => $q->whereNull('trainers.user_id')->orWhere('trainers.user_id', '!=', $user->getKey()));
        $trainers = match (Scopes::of($user, Permissions::UNAVAILABILITIES_VALIDATE)) {
            null, AccessScope::Trainer => $trainers->whereRaw('false'),
            AccessScope::All => $trainers,
            AccessScope::Own => $trainers->where('trainers.created_by', $user->getKey()),
            AccessScope::Das => $trainers->whereIn('trainers.id', TrainerDas::query()->whereIn('das_id', UserDas::ids($user))->select('trainer_id')),
        };
        if (! $user->can(Permissions::UNAVAILABILITIES_VALIDATE)) {
            $trainers->whereRaw('false');
        }

        return TrainerUnavailability::query()->whereIn('trainer_id', $trainers->select('trainers.id'));
    }

    /**
     * The pending unavailabilities the user may decide, soonest first.
     *
     * @return Builder<TrainerUnavailability>
     */
    public static function pending(User $user): Builder
    {
        return self::reachable($user)->where('status', TrainerUnavailability::PENDING)->orderBy('starts_at')->orderBy('id');
    }

    public static function approve(TrainerUnavailability $unavailability, User $user): void
    {
        self::decide($unavailability, $user, TrainerUnavailability::APPROVED, null);
    }

    public static function refuse(TrainerUnavailability $unavailability, User $user, ?string $reason): void
    {
        self::decide($unavailability, $user, TrainerUnavailability::REFUSED, $reason);
    }

    private static function decide(TrainerUnavailability $unavailability, User $user, string $status, ?string $reason): void
    {
        DB::transaction(function () use ($unavailability, $user, $status, $reason): void {
            $locked = TrainerUnavailability::query()->whereKey($unavailability->getKey())->lockForUpdate()->firstOrFail();
            if ($locked->status !== TrainerUnavailability::PENDING) {
                throw new UserFacingHttpException(409, self::ALREADY);
            }
            $locked->forceFill([
                'status' => $status, 'decided_by' => $user->getKey(), 'decided_at' => now(),
                'refusal_reason' => $status === TrainerUnavailability::REFUSED ? $reason : null,
            ])->save();
            $unavailability->setRawAttributes($locked->getAttributes(), true);
        });
    }
}
