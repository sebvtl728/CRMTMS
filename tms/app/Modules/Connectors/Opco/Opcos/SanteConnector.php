<?php

namespace App\Modules\Connectors\Opco\Opcos;

use App\Modules\Connectors\Opco\OpcoConnector;

final class SanteConnector extends OpcoConnector
{
    public static function key(): string
    {
        return 'opco_sante';
    }

    public static function label(): string
    {
        return 'OPCO Santé (API Convergence)';
    }

    public static function officialKey(): string
    {
        return 'sante';
    }
}
