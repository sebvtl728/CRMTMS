<?php

namespace App\Modules\Api;

use App\Modules\Core\Access\Role;

/**
 * Right of the Api module: manage the access keys, switch the functions on
 * and read the call log (Administration › API). No scope.
 */
final class Permissions
{
    public const MANAGE = 'api.manage';

    public const GROUP = 'API';

    /** @return array<string, array{0: string, 1: string}> */
    public static function labels(): array
    {
        return [
            self::MANAGE => ["Gérer l'API", "Allumer les fonctions de l'API, créer et révoquer les clés d'accès des outils branchés, consulter le journal des appels."],
        ];
    }

    /** @return list<string> */
    public static function defaultsFor(Role $role): array
    {
        return $role === Role::AdminOrganisme ? [self::MANAGE] : [];
    }
}
