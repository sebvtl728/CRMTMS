<?php

namespace App\Modules\Marches\Billing;

use App\Modules\Core\References\ReferenceItem;
use App\Modules\Marches\Commitments\CommitmentFundingLink;
use App\Modules\Marches\Orders\CommitmentOrder;

/**
 * What Marches tells Finance about the fundings linked to a lot (spec M4
 * § 5.2): those of a commitment invoiced globally (any mode but
 * « dossier ») are invoiced elsewhere than on their dossier
 * (Finance\Public\InvoicedElsewhere); those of a commitment billed per
 * dossier carry the market reference on their invoices
 * (Finance\Public\CommitmentReferences): the lot's order number when it has
 * one order, else the market number. Two queries whatever the number.
 */
final class MarketFundings
{
    /**
     * @param  list<string>  $fundingIds
     * @return array<string, string> funding id => mention
     */
    public static function invoicedElsewhere(array $fundingIds): array
    {
        $found = [];
        foreach (self::links($fundingIds) as $link) {
            if ($link['mode'] !== null && $link['mode'] !== 'dossier') {
                $found[$link['funding_id']] = $link['label'];
            }
        }

        return $found;
    }

    /** @return array{buyer_reference: string, label: string}|null */
    public static function reference(string $fundingId): ?array
    {
        $link = self::links([$fundingId])[0] ?? null;
        if ($link === null || $link['mode'] !== 'dossier') {
            return null;
        }
        $orders = CommitmentOrder::query()->where('lot_id', $link['lot_id'])->pluck('number')->all();

        return ['buyer_reference' => count($orders) === 1 ? (string) $orders[0] : $link['reference'], 'label' => $link['label']];
    }

    /**
     * @param  list<string>  $fundingIds
     * @return list<array{funding_id: string, lot_id: string, mode: ?string, reference: string, label: string}>
     */
    private static function links(array $fundingIds): array
    {
        if ($fundingIds === []) {
            return [];
        }
        $rows = CommitmentFundingLink::query()
            ->join('commitment_lots', 'commitment_lots.id', '=', 'commitment_funding_links.lot_id')
            ->join('public_commitments', 'public_commitments.id', '=', 'commitment_lots.commitment_id')
            ->whereIn('commitment_funding_links.funding_id', $fundingIds)
            ->whereNull('commitment_lots.deleted_at')->whereNull('public_commitments.deleted_at')
            ->get(['commitment_funding_links.funding_id', 'commitment_funding_links.lot_id', 'commitment_lots.number', 'public_commitments.reference',
                'public_commitments.title', 'public_commitments.billing_mode_id']);
        $modes = ReferenceItem::withTrashed()->whereKey($rows->pluck('billing_mode_id')->filter()->unique()->values()->all())->get(['id', 'meta'])
            ->mapWithKeys(fn (ReferenceItem $i) => [$i->id => data_get($i->meta, 'billing')])->all();

        return $rows->map(function ($row) use ($modes): array {
            $reference = mb_substr((string) ($row->getAttribute('reference') ?? $row->getAttribute('title')), 0, 60);

            return [
                'funding_id' => (string) $row->funding_id,
                'lot_id' => (string) $row->lot_id,
                'mode' => $modes[$row->getAttribute('billing_mode_id')] ?? null,
                'reference' => $reference,
                'label' => 'Marché n° '.$reference.' – lot '.$row->getAttribute('number'),
            ];
        })->values()->all();
    }
}
