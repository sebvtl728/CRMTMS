<?php

namespace App\Modules\Marches\Tenders;

use App\Modules\Core\References\ReferenceItem;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Crm\Public\Opportunities;
use App\Modules\Marches\Money;
use Brick\Math\BigDecimal;
use Illuminate\Validation\ValidationException;

/**
 * The lots drive the appel d'offres (spec M3 § 8.1): its amount is the sum
 * of the lots still in play (not lost, not unsuccessful); once no lot waits,
 * one won lot wins it, all unsuccessful make it « Infructueux », otherwise it
 * is lost, with the loss reason the lots give (meta.tender). Never changes a
 * lot. Results, stages and reasons are found by meta, never by code.
 */
final class TenderStageSync
{
    public const NO_WON_LOT = 'Indiquez d\'abord le lot gagné.';

    public function __construct(private readonly Opportunities $opportunities) {}

    public function apply(Tender $tender): void
    {
        $lots = TenderLot::query()->where('tender_id', $tender->id)->get(['amount', 'result_id']);
        $outcomes = self::outcomes($lots->pluck('result_id')->all());

        $cents = $lots->reject(fn (TenderLot $l) => in_array($outcomes[$l->result_id] ?? null, ['lost', 'unsuccessful'], true))
            ->sum(fn (TenderLot $l) => $l->amount === null ? 0 : Money::cents((string) $l->amount));
        $this->opportunities->setAmount($tender->opportunity_id, (string) BigDecimal::ofUnscaledValue($cents, 2));

        $results = $lots->map(fn (TenderLot $l) => $outcomes[$l->result_id] ?? null);
        if ($lots->isEmpty() || $results->contains(null)) {
            return;
        }

        if ($results->contains('won')) {
            $stage = self::stage(fn (array $m) => ($m['outcome'] ?? null) === 'won');
            $reason = null;
        } elseif ($results->every(fn (?string $r) => $r === 'unsuccessful')) {
            $stage = self::stage(fn (array $m) => ($m['outcome'] ?? null) === 'lost' && ($m['tender'] ?? null) === 'unsuccessful');
            $reason = self::lossReason('unsuccessful');
        } else {
            $stage = self::stage(fn (array $m) => ($m['outcome'] ?? null) === 'lost' && ! isset($m['tender']));
            $reason = self::lossReason('lots_lost');
        }
        if ($stage !== null) {
            $this->opportunities->moveTo($tender->opportunity_id, $stage, $reason);
        }
    }

    /**
     * Declared to the CRM (OpportunityKinds beforeMove): « Gagné » needs a
     * won lot, whoever moves the opportunity.
     */
    public static function checkMove(string $opportunityId, ReferenceItem $to): void
    {
        if (($to->meta['outcome'] ?? null) !== 'won') {
            return;
        }
        $tender = Tender::query()->where('opportunity_id', $opportunityId)->first();
        if ($tender === null) {
            return;
        }
        $results = TenderLot::query()->where('tender_id', $tender->id)->pluck('result_id')->all();
        if (! in_array('won', self::outcomes($results), true)) {
            throw ValidationException::withMessages(['stage_id' => self::NO_WON_LOT]);
        }
    }

    /**
     * @param  list<string>  $resultIds
     * @return array<string, ?string> meta.outcome of each result
     */
    private static function outcomes(array $resultIds): array
    {
        return ReferenceItem::withTrashed()->where('list', ReferenceList::TenderLotResult)->whereIn('id', array_unique($resultIds))->get(['id', 'meta'])
            ->mapWithKeys(fn (ReferenceItem $i) => [(string) $i->id => $i->meta['outcome'] ?? null])->all();
    }

    /** The active tender stage whose meta matches, first in order. */
    private static function stage(callable $matches): ?ReferenceItem
    {
        return ReferenceItem::query()->where('list', ReferenceList::TenderStage)->where('is_active', true)
            ->orderBy('position')->orderBy('label')->get()->first(fn (ReferenceItem $i) => $matches($i->meta ?? []));
    }

    private static function lossReason(string $tender): ?string
    {
        return ReferenceItem::query()->where('list', ReferenceList::LossReason)->orderBy('position')->get(['id', 'meta'])
            ->first(fn (ReferenceItem $i) => ($i->meta['tender'] ?? null) === $tender)?->id;
    }
}
