<?php

namespace App\Modules\Crm\Partners;

use App\Modules\Core\Access\AccessScope;
use App\Modules\Core\Access\Scopes;
use App\Modules\Core\Users\User;
use App\Modules\Crm\Permissions;
use App\Modules\Crm\Visibility\CrmVisibility;
use Illuminate\Database\Eloquent\Builder;

/**
 * Who sees and changes a partner sale, by the scope of the right (never a
 * role name): own = its responsible, das = its DAS among the followed ones,
 * all = every sale. The offers are seen by any holder of the « Consulter »
 * right and managed with « Gérer » on the « Tout » scope.
 */
final class PartnerVisibility
{
    /**
     * @param  Builder<PartnerSale>  $query
     * @return Builder<PartnerSale>
     */
    public static function sales(Builder $query, User $user, string $permission = Permissions::PARTNERS_VIEW): Builder
    {
        return match (Scopes::of($user, $permission)) {
            AccessScope::All => $query,
            AccessScope::Das => $query->whereIn('partner_sales.das_id', CrmVisibility::followedDas($user)),
            AccessScope::Own => $query->where('partner_sales.responsible_user_id', $user->getKey()),
            default => $query->whereRaw('false'),
        };
    }

    public static function allows(PartnerSale $sale, User $user, string $permission = Permissions::PARTNERS_VIEW): bool
    {
        return self::sales(PartnerSale::query()->whereKey($sale->getKey()), $user, $permission)->exists();
    }

    public static function managesOffers(User $user): bool
    {
        return Scopes::of($user, Permissions::PARTNERS_MANAGE) === AccessScope::All;
    }
}
