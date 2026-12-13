<?php

namespace App\Modules\Crm\Quotes;

use App\Modules\Crm\Opportunities\Opportunity;
use App\Modules\Crm\Opportunities\OpportunityStage;
use App\Modules\Crm\Public\OpportunityKinds;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * An accepted quote wins its opportunity (UX audit 2026-12-13): « Gagné »
 * on the day of the acceptance, the amount becoming the quote's total HT,
 * without a confirmation window. Called after the acceptance is committed
 * (by hand or by the online signature): a move the opportunity refuses
 * (OpportunityKinds beforeMove) leaves the quote accepted and the
 * opportunity as it is; the caller may then propose « Gagné ».
 */
final class QuoteWin
{
    public function __construct(private readonly OpportunityStage $stages) {}

    /** Whether the opportunity is now won by this quote. */
    public function win(Quote $quote, CarbonImmutable $on): bool
    {
        $opportunity = Opportunity::query()->find($quote->opportunity_id);
        if ($opportunity === null || $opportunity->won_on !== null || $opportunity->lost_on !== null) {
            return false;
        }
        $won = OpportunityStage::closingStage('won', OpportunityKinds::stagesOf($opportunity->kind));
        if ($won === null) {
            return false;
        }

        try {
            DB::transaction(function () use ($opportunity, $won, $on, $quote): void {
                $this->stages->move($opportunity, $won, null, null, $on);
                $opportunity->forceFill(['amount' => $quote->total_ht])->save();
            });
        } catch (ValidationException) {
            return false;
        }

        return true;
    }
}
