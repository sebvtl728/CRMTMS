<?php

namespace App\Modules\Marches\Billing;

use App\Modules\Finance\Public\CommitmentInvoices;
use App\Modules\Marches\Commitments\CommitmentFundingLink;
use App\Modules\Marches\Commitments\CommitmentLot;
use App\Modules\Marches\Commitments\PublicCommitment;
use App\Modules\Sessions\Public\SessionLookup;
use Illuminate\Validation\ValidationException;

/**
 * What a validated market invoice freezes (spec M4 § 6): a funding of a lot
 * whose quantities it settles (or of a commitment with a schedule invoiced)
 * is no longer detached nor moved, and the billing mode of an invoiced
 * commitment no longer changes. A total credit note frees them; a draft
 * never locks (re-checked at its validation).
 */
final class BillingLocks
{
    public const FUNDING_LOCKED = 'Ce financement figure sur une facture de marché validée : faites d\'abord un avoir.';

    public const COMPANY_LOCKED = 'Cet engagement a des factures validées : sa société ne change plus.';

    public const PRICING_LOCKED = 'Des sessions de ce lot sont facturées : son prix, son unité et son indemnité ne changent plus (faites d\'abord un avoir).';

    public const SESSION_LINK_INVOICED = 'Cette session est facturée par le marché : elle ne se détache plus du lot (faites d\'abord un avoir).';

    public const DOSSIERS_INVOICED = 'Des dossiers de cette session sont déjà facturés : faites-en d\'abord l\'avoir avant de la ranger sous un lot au forfait par session.';

    public const MODE_LOCKED = 'Cet engagement a des factures validées : son mode de facturation ne change plus.';

    /** Whether validated pieces of the commitment still invoice something (net of their credit notes). */
    public static function commitmentInvoiced(string $commitmentId): bool
    {
        $issued = array_filter(CommitmentInvoices::documents([$commitmentId])[$commitmentId] ?? [], fn (array $d) => $d['status'] !== 'draft');

        return array_sum(array_column($issued, 'total_ht_cents')) > 0;
    }

    /**
     * @param  list<string>  $fundingIds
     *
     * @throws ValidationException
     */
    public static function ensureFundingsFree(array $fundingIds): void
    {
        if ($fundingIds === []) {
            return;
        }
        $lotIds = CommitmentFundingLink::query()->whereIn('funding_id', $fundingIds)->distinct()->pluck('lot_id')->all();
        $lots = CommitmentLot::query()->whereKey($lotIds)->get(['id', 'commitment_id']);
        // Same lock as the billing and the validation check (MarchesDueCheck): no invoice validated while the link goes.
        PublicCommitment::query()->whereKey($lots->pluck('commitment_id')->unique()->values()->all())->orderBy('id')->lockForUpdate()->get(['id']);
        foreach (CommitmentLot::query()->with('commitment')->whereKey($lotIds)->get() as $lot) {
            if (self::lotInvoiced($lot)) {
                throw ValidationException::withMessages(['funding_id' => self::FUNDING_LOCKED]);
            }
        }
    }

    /**
     * Whether a validated market invoice still settles one of $sessionIds
     * of $lotId (« lot:<lot>:session:<id>: » keys, net of credit notes).
     *
     * @param  list<string>  $sessionIds
     */
    public static function sessionsInvoiced(string $commitmentId, string $lotId, array $sessionIds): bool
    {
        if ($sessionIds === []) {
            return false;
        }
        foreach (CommitmentInvoices::settled([$commitmentId])[$commitmentId] ?? [] as $key => $quantity) {
            foreach ($sessionIds as $sessionId) {
                if ($quantity > 0 && str_starts_with($key, "lot:{$lotId}:session:{$sessionId}:")) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Whether a validated market invoice still settles a flat price or a
     * cancellation fee of a session of $lot; with $unitChanged, any quantity
     * of the lot (hours or places billed in the old unit would be orphaned).
     */
    public static function lotPricingLocked(CommitmentLot $lot, bool $unitChanged = false): bool
    {
        foreach (CommitmentInvoices::settled([$lot->commitment_id])[$lot->commitment_id] ?? [] as $key => $quantity) {
            if ($quantity > 0 && str_starts_with($key, 'lot:'.$lot->id.':')
                && ($unitChanged || str_ends_with($key, ':session') || str_ends_with($key, ':cancellation'))) {
                return true;
            }
        }

        return false;
    }

    /** Whether validated Finance invoices of a dossier of $sessionId still invoice it (a « session » lot would bill it twice). */
    public static function sessionDossiersInvoiced(string $sessionId): bool
    {
        return CommitmentInvoices::dossiersInvoiced(SessionLookup::dossiersOfSessions([$sessionId])[$sessionId] ?? []) !== [];
    }

    private static function lotInvoiced(CommitmentLot $lot): bool
    {
        $commitment = $lot->commitment;
        $mode = CommitmentBilling::mode($commitment);
        if ($mode === null || $mode === 'dossier') {
            return false;
        }
        if ($mode === 'schedule') {
            return self::commitmentInvoiced($commitment->id);
        }
        foreach (CommitmentInvoices::settled([$commitment->id])[$commitment->id] ?? [] as $key => $quantity) {
            if ($quantity > 0 && str_starts_with($key, 'lot:'.$lot->id.':')) {
                return true;
            }
        }

        return false;
    }
}
