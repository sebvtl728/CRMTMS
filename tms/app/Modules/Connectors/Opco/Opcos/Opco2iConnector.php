<?php

namespace App\Modules\Connectors\Opco\Opcos;

use App\Modules\Connectors\Opco\OpcoConnector;

final class Opco2iConnector extends OpcoConnector
{
    public static function key(): string
    {
        return 'opco_2i';
    }

    public static function label(): string
    {
        return 'OPCO 2i (API Convergence)';
    }

    public static function officialKey(): string
    {
        return 'opco_2i';
    }
}
