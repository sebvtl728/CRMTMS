<?php

namespace App\Modules\Marches\Region;

use App\Modules\Core\Users\User;
use App\Modules\Marches\Commitments\PublicCommitment;
use App\Modules\Marches\MarchesVisibility;
use App\Modules\Marches\Permissions;
use App\Modules\Sessions\Public\SessionLookup;

/**
 * Who reads and writes the Région form of an enrolment (Marchés M6b):
 * marches.view to read, marches.manage to write, in the scope of the
 * commitment; or sessions.dossiers.update on the dossier (the person who
 * runs the entry interview) for both. No new right.
 */
final class RegionAccess
{
    /** Sensitive data (NIR in clear, BOE), as the RQTH of a candidature. */
    public const NIR = 'admissions.sensitive.view';

    public const BOE = 'admissions.rqth.view';

    /** @param array{dossier_id: string, commitment_id: string} $enrolment */
    public static function can(User $user, array $enrolment, bool $write): bool
    {
        if (SessionLookup::canUpdateDossier($user, $enrolment['dossier_id'])) {
            return true;
        }
        $commitment = PublicCommitment::query()->find($enrolment['commitment_id']);

        return $commitment !== null && MarchesVisibility::allows($user, $write ? Permissions::MANAGE : Permissions::VIEW, $commitment);
    }

    public static function nir(User $user): bool
    {
        return $user->can(self::NIR);
    }

    public static function boe(User $user): bool
    {
        return $user->can(self::BOE);
    }
}
