<?php

namespace App\Modules\Marches;

use App\Modules\Core\Access\AccessScope;
use App\Modules\Core\Access\Role;

/**
 * Rights of the Marches module (public commitments: markets, framework
 * agreements, conventions, individual aids), both with a scope: « Les
 * siens » (responsible or creator), « Ses DAS », « Tout l'organisme ».
 */
final class Permissions
{
    public const VIEW = 'marches.view';

    public const MANAGE = 'marches.manage';

    public const GROUP = 'Marchés publics';

    /** @return array<string, array{0: string, 1: string}> */
    public static function labels(): array
    {
        return [
            self::VIEW => ['Consulter les marchés publics', 'Voir les marchés, conventions et aides de la Région et des acheteurs publics, leurs lots et leurs places.'],
            self::MANAGE => ['Gérer les marchés publics', 'Créer et modifier les engagements publics et leurs lots, y rattacher des sessions et des financements.'],
        ];
    }

    /** @return list<string> */
    public static function all(): array
    {
        return [self::VIEW, self::MANAGE];
    }

    /** @return list<string> */
    public static function scoped(): array
    {
        return self::all();
    }

    /** @return list<string> */
    public static function defaultsFor(Role $role): array
    {
        return match ($role) {
            Role::AdminOrganisme, Role::Direction, Role::ResponsableDas => [self::VIEW, self::MANAGE],
            Role::Assistant => [self::VIEW],
            default => [],
        };
    }

    /** @return array<string, AccessScope> */
    public static function defaultScopesFor(Role $role): array
    {
        return match ($role) {
            Role::ResponsableDas => array_fill_keys(self::all(), AccessScope::Das),
            default => [],
        };
    }

    /**
     * Prerequisite of each dependent right (the « Rôles et droits » screen
     * grants it along and revokes the dependents with it).
     *
     * @return array<string, string>
     */
    public static function requires(): array
    {
        return ['marches.manage' => 'marches.view'];
    }
}
