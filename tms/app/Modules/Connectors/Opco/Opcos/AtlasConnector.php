<?php

namespace App\Modules\Connectors\Opco\Opcos;

use App\Modules\Connectors\Opco\OpcoConnector;

final class AtlasConnector extends OpcoConnector
{
    public static function key(): string
    {
        return 'opco_atlas';
    }

    public static function label(): string
    {
        return 'ATLAS (API Convergence)';
    }

    public static function officialKey(): string
    {
        return 'atlas';
    }
}
