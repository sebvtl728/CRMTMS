<?php

namespace App\Modules\Connectors\Opco\Opcos;

use App\Modules\Connectors\Opco\OpcoConnector;

final class ConstructysConnector extends OpcoConnector
{
    public static function key(): string
    {
        return 'opco_constructys';
    }

    public static function label(): string
    {
        return 'Constructys (API Convergence)';
    }

    public static function officialKey(): string
    {
        return 'constructys';
    }
}
