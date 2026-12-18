<?php

namespace App\Modules\Connectors\Opco\Opcos;

use App\Modules\Connectors\Opco\OpcoConnector;

final class MobilitesConnector extends OpcoConnector
{
    public static function key(): string
    {
        return 'opco_mobilites';
    }

    public static function label(): string
    {
        return 'OPCO Mobilités (API Convergence)';
    }

    public static function officialKey(): string
    {
        return 'mobilites';
    }
}
