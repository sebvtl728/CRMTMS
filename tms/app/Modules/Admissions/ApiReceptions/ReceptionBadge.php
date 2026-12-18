<?php

namespace App\Modules\Admissions\ApiReceptions;

use App\Modules\Admissions\Permissions;
use App\Modules\Core\Users\User;

/**
 * Red counter of « Reçues par l'API » in the menu: the pending receptions the
 * user may review (same query as the list); 0 without the right. Not cached:
 * one indexed count, so it drops as soon as a reception is handled.
 */
final class ReceptionBadge
{
    public static function count(User $user): int
    {
        if (! $user->can(Permissions::API_RECEPTIONS_REVIEW)) {
            return 0;
        }

        return ReceptionReview::visible(ApiReception::query(), $user)->where('status', ApiReception::PENDING)->count();
    }
}
