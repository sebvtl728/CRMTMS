<?php

namespace App\Modules\Finance\Billing;

use App\Modules\Finance\Public\InvoicedElsewhere;
use App\Modules\Sessions\Public\Billing;

/**
 * The dossiers as Finance bills them: Sessions\Public\Billing::dossier(s),
 * each funding invoiced elsewhere (InvoicedElsewhere: a public commitment)
 * marked external_billing (its part leaves what the contractor owes) and
 * market_billed (the mention; null otherwise). Every Finance reading of a
 * dossier goes through here, so that the due, the drafts, the validation
 * and the screens agree.
 */
final class Dossiers
{
    /** @return array<string, mixed>|null */
    public static function one(string $dossierId): ?array
    {
        return self::many([$dossierId])[strtolower($dossierId)] ?? null;
    }

    /**
     * @param  list<string>  $dossierIds
     * @return array<string, array<string, mixed>>
     */
    public static function many(array $dossierIds): array
    {
        $dossiers = Billing::dossiers($dossierIds);
        $ids = [];
        foreach ($dossiers as $dossier) {
            foreach ($dossier['fundings'] as $funding) {
                $ids[] = (string) $funding['id'];
            }
        }
        $elsewhere = InvoicedElsewhere::of($ids);
        // A dossier all of whose enrolments are in sessions billed by a market: invoiced there as a whole.
        $sessionIds = array_values(array_unique(array_merge([], ...array_map(fn (array $d) => array_map('strval', array_column($d['enrolments'], 'session_id')), array_values($dossiers)))));
        $marketSessions = InvoicedElsewhere::sessionsOf($sessionIds);
        foreach ($dossiers as $id => $dossier) {
            $sessions = array_map('strval', array_column($dossier['enrolments'], 'session_id'));
            $whole = $sessions !== [] && array_diff($sessions, array_keys($marketSessions)) === [] ? $marketSessions[$sessions[0]] : null;
            $dossiers[$id]['market_billed'] = $whole;
            foreach ($dossier['fundings'] as $i => $funding) {
                $mention = $whole ?? $elsewhere[(string) $funding['id']] ?? null;
                $dossiers[$id]['fundings'][$i]['market_billed'] = $mention;
                if ($mention !== null) {
                    $dossiers[$id]['fundings'][$i]['external_billing'] = true;
                }
            }
        }

        return $dossiers;
    }
}
