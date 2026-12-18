<?php

namespace App\Modules\Opco;

use App\Modules\Core\Audit\MorphAliases;
use App\Modules\Core\Users\User;
use App\Modules\Finance\Public\InstalmentDueCheck;
use App\Modules\Finance\Public\InvoicedElsewhere;
use App\Modules\Finance\Public\ValidatedInvoices;
use App\Modules\Opco\Billing\OpcoInstalmentBilling;
use App\Modules\Opco\Blocks\OpcoDossierBlock;
use App\Modules\Opco\Linking\OpcoFundings;
use App\Modules\Opco\Models\OpcoDossier;
use App\Modules\Opco\Models\OpcoInvoiceTransmission;
use App\Modules\Opco\Todo\OpcoTodo;
use App\Modules\Opco\Transmission\OpcoTransmissions;
use App\Modules\Sessions\Public\BillingGuards;
use App\Modules\Sessions\Public\DossierBlocks;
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

    public function boot(): void
    {
        // A linked funding is invoiced by instalments (Finance leaves it out of the ordinary billing) and keeps its funder.
        InvoicedElsewhere::register('opco', fn (array $fundingIds): array => OpcoFundings::invoicedElsewhere($fundingIds));
        OpcoTodo::register();
        DossierBlocks::register('opco.dossier', fn (string $dossierId, User $viewer) => OpcoDossierBlock::for($dossierId, $viewer), 25);
        ValidatedInvoices::register('opco', fn (array $piece) => OpcoTransmissions::onValidated($piece));
        InstalmentDueCheck::register('opco', fn (array $draft) => OpcoInstalmentBilling::check($draft));
        BillingGuards::register(BillingGuards::FUNDER_LOCKED, 'opco.linked', fn (string $fundingId): ?string => OpcoFundings::funderLocked($fundingId));
    }
}
