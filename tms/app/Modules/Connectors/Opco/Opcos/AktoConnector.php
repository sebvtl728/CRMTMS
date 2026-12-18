<?php

namespace App\Modules\Connectors\Opco\Opcos;

use App\Modules\Connectors\Opco\OpcoConnector;

final class AktoConnector extends OpcoConnector
{
    public static function key(): string
    {
        return 'opco_akto';
    }

    public static function label(): string
    {
        return 'AKTO (API Convergence)';
    }

    public static function officialKey(): string
    {
        return 'akto';
    }
}
