<?php

namespace App\Modules\Questionnaires;

use App\Modules\Core\Access\Role;

/**
 * Rights of the Questionnaires module: read the results of the sessions in
 * the scope of questionnaires.view (page « Questionnaires », export) and keep the templates and the delay of
 * the cold questionnaire. Launching or reading the questionnaires of one
 * session follows the rights on that session (Sessions\Public\Surveys).
 */
final class Permissions
{
    public const VIEW = 'questionnaires.view';

    public const MANAGE = 'questionnaires.manage';

    public const GROUP = 'Questionnaires';

    /** @return array<string, array{0: string, 1: string}> */
    public static function labels(): array
    {
        return [
            self::VIEW => ['Consulter les résultats des questionnaires', 'Voir les résultats de satisfaction des sessions et les exporter. « Ses fiches » : les sessions dont il est responsable ou qu\'il a créées ; « Ses DAS » : celles de ses DAS ; « Ses séances » : celles où il est formateur.'],
            self::MANAGE => ['Paramétrer les questionnaires', 'Créer et modifier les modèles de questionnaires, choisir ceux par défaut et le délai du questionnaire à froid.'],
        ];
    }

    /** @return list<string> */
    public static function all(): array
    {
        return [self::VIEW, self::MANAGE];
    }

    /** @return list<string> */
    public static function defaultsFor(Role $role): array
    {
        return match ($role) {
            Role::AdminOrganisme, Role::Direction => [self::VIEW, self::MANAGE],
            Role::ResponsableDas, Role::Assistant => [self::VIEW],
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
        return [];
    }
}
