<?php

namespace App\Modules\Opco;

use App\Modules\Core\Audit\MorphAliases;
use App\Modules\Opco\Models\OpcoDossier;
use App\Modules\Opco\Models\OpcoInvoiceTransmission;
use Illuminate\Support\ServiceProvider;

/**
 * Module Opco: follows the apprenticeship contracts funded by an OPCO
 * through the API Convergence (connector Connectors\Opco). See CLAUDE.md.
 */
class OpcoServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        MorphAliases::register([
            OpcoDossier::MORPH_ALIAS => OpcoDossier::class,
            OpcoInvoiceTransmission::MORPH_ALIAS => OpcoInvoiceTransmission::class,
        ]);
    }

    public function boot(): void {}
}
