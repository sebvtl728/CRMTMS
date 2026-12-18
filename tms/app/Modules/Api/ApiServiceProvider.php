<?php

namespace App\Modules\Api;

use App\Modules\Api\Figures\FiguresHandler;
use App\Modules\Api\Keys\ApiKey;
use App\Modules\Api\Public\ApiFunctions;
use App\Modules\Core\Access\Permissions as CorePermissions;
use App\Modules\Core\Access\ScreenModule;
use App\Modules\Core\Audit\MorphAliases;
use Illuminate\Support\ServiceProvider;

/**
 * External API (/api/v1): access keys, function switches, call log. The
 * other modules declare their handlers through Api\Public\*.
 */
class ApiServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // In register(): AccessServiceProvider::boot defines one gate per catalogue right.
        CorePermissions::registerModule('api', [Permissions::MANAGE], Permissions::defaultsFor(...), Permissions::labels(), Permissions::GROUP, screen: ScreenModule::Admin);
    }

    public function boot(): void
    {
        MorphAliases::register(['api_key' => ApiKey::class]);
        // GET /api/v1/chiffres: the indicators declared by the modules (Api\Public\ApiFigures).
        ApiFunctions::register('figures.read', FiguresHandler::handle(...));
    }
}
