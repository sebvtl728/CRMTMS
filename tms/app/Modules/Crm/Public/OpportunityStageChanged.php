<?php

namespace App\Modules\Crm\Public;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * An opportunity changed stage (OpportunityStage::move), dispatched after
 * the commit. Other modules listen to it (Marchés: an « appel d'offres »).
 */
final class OpportunityStageChanged
{
    use Dispatchable;

    public function __construct(
        public readonly string $opportunityId,
        public readonly string $kind,
        public readonly ?string $fromStageId,
        public readonly string $toStageId,
        public readonly ?string $outcome,
    ) {}
}
