<?php

namespace App\Modules\Connectors\Opco\Opcos;

use App\Modules\Connectors\Opco\OpcoConnector;

final class OpcoEpConnector extends OpcoConnector
{
    public static function key(): string
    {
        return 'opco_ep';
    }

    public static function label(): string
    {
        return 'OPCO EP (API Convergence)';
    }

    public static function officialKey(): string
    {
        return 'opco_ep';
    }

    /** « CFA key Info » still in development at OPCO EP (CFADock, Accrochage, 28/07/2026). */
    public static function readsCfaKeyInfo(): bool
    {
        return false;
    }
}
