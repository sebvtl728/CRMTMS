<?php

namespace App\Modules\Marches;

use App\Modules\Core\Access\AccessScope;
use App\Modules\Core\Access\Scopes;
use App\Modules\Core\Users\User;
use App\Modules\Crm\Public\UserDas;
use App\Modules\Marches\Commitments\PublicCommitment;
use Illuminate\Database\Eloquent\Builder;

/**
 * Which public commitments a right reaches, by its scope: « Les siens »
 * (responsible or creator), « Ses DAS » (its DAS among those the user
 * follows, or his own; a commitment without DAS is then his own only),
 * « Tout l'organisme ». Without the right: none.
 */
final class MarchesVisibility
{
    /**
     * @param  Builder<PublicCommitment>|null  $query
     * @return Builder<PublicCommitment>
     */
    public static function commitments(User $user, string $permission, ?Builder $query = null): Builder
    {
        $query ??= PublicCommitment::query();
        $scope = $user->can($permission) ? Scopes::of($user, $permission) : null;
        $own = fn (Builder $q) => $q->where('public_commitments.responsible_user_id', $user->getKey())->orWhere('public_commitments.created_by', $user->getKey());

        return match ($scope) {
            AccessScope::All => $query,
            AccessScope::Das => $query->where(fn (Builder $q) => $q->whereIn('public_commitments.das_id', UserDas::ids($user))->orWhere($own)),
            AccessScope::Own => $query->where($own),
            default => $query->whereRaw('false'),
        };
    }

    public static function allows(User $user, string $permission, PublicCommitment $commitment): bool
    {
        return self::commitments($user, $permission)->whereKey($commitment->getKey())->exists();
    }
}
