<?php

namespace App\Modules\Api;

use App\Modules\Api\Figures\FiguresHandler;
use App\Modules\Api\Keys\ApiKey;
use App\Modules\Api\Public\ApiFunctions;
use App\Modules\Core\Access\Permissions as CorePermissions;
use App\Modules\Core\Access\ScreenModule;
use App\Modules\Core\Audit\MorphAliases;
use App\Modules\Crm\Public\FicheLinks;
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
        // A merged organisation hands its keys' prescriber role to the kept one.
        FicheLinks::registerMerge('api.keys', function (string $type, string $keepId, string $dropId): void {
            if ($type === 'organisation') {
                ApiKey::query()->where('prescriber_organisation_id', $dropId)->update(['prescriber_organisation_id' => $keepId]);
            }
        });
    }
}
