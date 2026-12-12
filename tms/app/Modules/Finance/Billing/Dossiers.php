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
        foreach ($dossiers as $id => $dossier) {
            foreach ($dossier['fundings'] as $i => $funding) {
                $mention = $elsewhere[(string) $funding['id']] ?? null;
                $dossiers[$id]['fundings'][$i]['market_billed'] = $mention;
                if ($mention !== null) {
                    $dossiers[$id]['fundings'][$i]['external_billing'] = true;
                }
            }
        }

        return $dossiers;
    }
}
