<?php

namespace App\Modules\Marches;

use App\Modules\Core\Access\Permissions as CorePermissions;
use App\Modules\Core\Guide\GuideSection;
use App\Modules\Core\Guide\UserGuide;
use Illuminate\Support\ServiceProvider;

/**
 * Module Marchés publics: public commitments (markets, framework agreements,
 * conventions, individual aids) with their lots, the sessions and fundings
 * linked to them and the places they hold. Reaches the other modules through
 * their public services only; no other module imports it.
 */
class MarchesServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        CorePermissions::registerModule('marches', Permissions::all(), Permissions::defaultsFor(...), Permissions::labels(), Permissions::GROUP, Permissions::scoped(), Permissions::defaultScopesFor(...));
    }

    public function boot(): void
    {
        foreach (self::guideSections() as $section) {
            UserGuide::register($section);
        }
    }

    /** @return list<GuideSection> */
    private static function guideSections(): array
    {
        $chapter = 'Marchés publics';

        return [
            new GuideSection('marches.read', $chapter, 'Consulter les marchés publics', 1, 'marches/consulter.md', [Permissions::VIEW]),
            new GuideSection('marches.manage', $chapter, 'Gérer les marchés publics', 2, 'marches/gerer.md', [Permissions::MANAGE, Permissions::VIEW]),
        ];
    }
}
