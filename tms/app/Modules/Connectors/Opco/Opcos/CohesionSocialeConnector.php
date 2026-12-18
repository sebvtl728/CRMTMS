<?php

namespace App\Modules\Connectors\Opco\Opcos;

use App\Modules\Connectors\Opco\OpcoConnector;

final class CohesionSocialeConnector extends OpcoConnector
{
    public static function key(): string
    {
        return 'opco_cohesion_sociale';
    }

    public static function label(): string
    {
        return 'OPCO Cohésion sociale (API Convergence)';
    }

    public static function officialKey(): string
    {
        return 'cohesion_sociale';
    }
}
