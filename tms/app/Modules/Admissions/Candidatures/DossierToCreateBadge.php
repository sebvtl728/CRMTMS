<?php

namespace App\Modules\Admissions\Candidatures;

use App\Modules\Admissions\Permissions;
use App\Modules\Admissions\Todo\AdmissionsTodo;
use App\Modules\Core\Tenancy\TenantContext;
use App\Modules\Core\Users\User;
use App\Modules\Sessions\Public\Admission;
use Illuminate\Support\Facades\Cache;

/**
 * Orange counter of « Dossiers » in the menu: the admitted candidates without
 * a live dossier that the user may create (same query as « À traiter » and the
 * linked list); 0 for who may not create one. Cached 60 s under the tenant.
 */
final class DossierToCreateBadge
{
    public const TTL = 60;

    public static function count(User $user): int
    {
        if (! $user->can(Permissions::CANDIDATURES_UPDATE) || Admission::dossierCreationDasIds($user) === []) {
            return 0;
        }
        $key = 'tenant:'.app(TenantContext::class)->id().':admissions:dossier_to_create:'.$user->id;

        return Cache::remember($key, self::TTL, fn (): int => AdmissionsTodo::dossiersToCreate($user));
    }
}
