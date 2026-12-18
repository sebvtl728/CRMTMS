<?php

namespace App\Modules\Connectors\Opco\Opcos;

use App\Modules\Connectors\Opco\OpcoConnector;

final class OpcommerceConnector extends OpcoConnector
{
    public static function key(): string
    {
        return 'opco_opcommerce';
    }

    public static function label(): string
    {
        return 'Opcommerce (API Convergence)';
    }

    public static function officialKey(): string
    {
        return 'opcommerce';
    }
}
