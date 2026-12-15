<?php

namespace App\Modules\Marches\Billing;

use App\Modules\Core\References\ReferenceItem;
use App\Modules\Marches\Commitments\CommitmentSessionLink;

/**
 * What Marches tells Finance about the sessions of « session » lots (spec
 * 2026-12-15 § 4.1, § 5 bis 3): billed per session by the market, their
 * dossiers are invoiced elsewhere as a whole
 * (Finance\Public\InvoicedElsewhere::registerSessions). Two queries
 * whatever the number of sessions.
 */
final class MarketSessions
{
    /**
     * @param  list<string>  $sessionIds
     * @return array<string, string> session id => « Facturé par le marché n° … – lot … »
     */
    public static function invoicedElsewhere(array $sessionIds): array
    {
        if ($sessionIds === []) {
            return [];
        }
        $session = ReferenceItem::query()->where('list', 'pricing_unit')->whereRaw("meta->>'unit' = 'session'")->withTrashed()->pluck('id')->all();
        if ($session === []) {
            return [];
        }
        $rows = CommitmentSessionLink::query()
            ->join('commitment_lots', 'commitment_lots.id', '=', 'commitment_session_links.lot_id')
            ->join('public_commitments', 'public_commitments.id', '=', 'commitment_lots.commitment_id')
            ->whereIn('commitment_session_links.training_session_id', $sessionIds)
            ->whereNull('commitment_lots.deleted_at')->whereNull('public_commitments.deleted_at')
            ->whereIn('commitment_lots.pricing_unit_id', $session)
            ->get(['commitment_session_links.training_session_id as session_id', 'commitment_lots.number as lot_number',
                'public_commitments.reference as reference', 'public_commitments.title as title']);

        $found = [];
        foreach ($rows as $row) {
            $found[(string) $row->getAttribute('session_id')] = 'Facturé par le marché n° '.($row->getAttribute('reference') ?? $row->getAttribute('title'))
                .' – lot '.$row->getAttribute('lot_number');
        }

        return $found;
    }
}
