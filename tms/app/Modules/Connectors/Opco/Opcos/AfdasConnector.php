<?php

namespace App\Modules\Connectors\Opco\Opcos;

use App\Modules\Connectors\Opco\OpcoConnector;

final class AfdasConnector extends OpcoConnector
{
    public static function key(): string
    {
        return 'opco_afdas';
    }

    public static function label(): string
    {
        return 'AFDAS (API Convergence)';
    }

    public static function officialKey(): string
    {
        return 'afdas';
    }
}
