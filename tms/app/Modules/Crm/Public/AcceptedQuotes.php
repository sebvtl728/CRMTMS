<?php

namespace App\Modules\Crm\Public;

use App\Modules\Core\Users\User;
use App\Modules\Crm\Permissions;
use App\Modules\Crm\Quotes\Quote;
use App\Modules\Crm\Quotes\QuoteLine;
use App\Modules\Crm\Quotes\QuoteSignatures;
use App\Modules\Crm\Quotes\QuoteStatus;
use App\Modules\Crm\Quotes\QuoteTotals;
use App\Modules\Crm\Visibility\CrmVisibility;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * Public read façade of the accepted quotes (lot 2a: « Créer le dossier »).
 * Only an accepted quote the viewer sees through crm.quotes.view, whose
 * opportunity and account are out of the trash. With $lock, the quote row is
 * locked until the end of the caller's transaction (one dossier per quote).
 */
final class AcceptedQuotes
{
    public function find(string $quoteId, User $viewer, bool $lock = false): ?AcceptedQuoteData
    {
        if (! Str::isUuid($quoteId)) {
            return null;
        }

        /** @var Quote|null $quote */
        $quote = CrmVisibility::quotes(Quote::query(), $viewer, Permissions::QUOTES_VIEW)
            ->whereKey($quoteId)
            ->where('status', QuoteStatus::Accepted->value)
            ->whereHas('opportunity', fn (Builder $q) => $q->whereNull('deleted_at'))
            ->with(['lines', 'opportunity', 'organisation', 'person'])
            ->when($lock, fn (Builder $q) => $q->lockForUpdate())
            ->first();

        $opportunity = $quote?->opportunity;
        if ($quote === null || $opportunity === null) {
            return null;
        }
        $account = self::account($quote);
        if ($account === null) {
            return null;
        }

        return new AcceptedQuoteData(
            id: $quote->id,
            number: $quote->number,
            company_id: $quote->company_id,
            account: $account,
            contact_person_id: $quote->contact_person_id,
            opportunity_id: $opportunity->id,
            das_id: $opportunity->das_id,
            lines: $quote->lines->map(fn (QuoteLine $line): array => [
                'training_id' => $line->training_id,
                'das_id' => $line->das_id,
                'label' => $line->label,
                'quantity' => (string) $line->quantity,
                'unit' => $line->unit,
                'unit_price_cents' => QuoteTotals::cents((string) $line->unit_price),
                'discount_percent' => (string) $line->discount_percent,
                'total_ht_cents' => QuoteTotals::cents((string) $line->total_ht),
                'session_start_on' => $line->session_start_on?->toDateString(),
                'session_end_on' => $line->session_end_on?->toDateString(),
                'training_session_id' => $line->training_session_id,
            ])->values()->all(),
            funding_mode_id: $quote->funding_mode_id ?? $opportunity->funding_mode_id,
        );
    }

    /**
     * The entreprise or the particulier of the quote; null when in the trash.
     *
     * @return array{type: 'organisation'|'person', id: string, label: string}|null
     */
    private static function account(Quote $quote): ?array
    {
        if ($quote->organisation_id !== null) {
            $organisation = $quote->organisation;

            return $organisation === null || $organisation->trashed() ? null
                : ['type' => 'organisation', 'id' => $organisation->id, 'label' => $organisation->name];
        }
        $person = $quote->person;

        return $person === null || $person->trashed() ? null
            : ['type' => 'person', 'id' => $person->id, 'label' => $person->fullName()];
    }

    /**
     * Estimated session dates of the lines of a quote, in the order of its
     * lines (no viewer: the dossier made from it reads them, its rights
     * checked by the caller). Empty for an unknown quote.
     *
     * @return list<array{training_id: ?string, starts_on: ?string, ends_on: ?string}>
     */
    public function sessionDates(string $quoteId): array
    {
        if (! Str::isUuid($quoteId)) {
            return [];
        }

        return QuoteLine::query()->where('quote_id', $quoteId)->orderBy('position')->orderBy('id')
            ->get(['training_id', 'session_start_on', 'session_end_on'])
            ->map(fn (QuoteLine $line): array => [
                'training_id' => $line->training_id,
                'starts_on' => $line->session_start_on?->toDateString(),
                'ends_on' => $line->session_end_on?->toDateString(),
            ])->values()->all();
    }

    /**
     * The address a quote reached its customer at (no viewer: the
     * documents of the dossier made from it): the signer's when signed
     * online, else the address it was last sent to, else the one frozen
     * when sent. Null when none.
     */
    public function recipientEmail(string $quoteId): ?string
    {
        if (! Str::isUuid($quoteId)) {
            return null;
        }
        $quote = Quote::query()->find($quoteId, ['id', 'email_message', 'recipient_snapshot']);
        if ($quote === null) {
            return null;
        }
        $signature = QuoteSignatures::state($quote);
        foreach ([
            ($signature['status'] ?? null) === 'signed' ? $signature['email'] : null,
            $quote->email_message['to'] ?? null,
            $quote->recipient_snapshot['email'] ?? null,
        ] as $email) {
            if (is_string($email) && filter_var(trim($email), FILTER_VALIDATE_EMAIL) !== false) {
                return trim($email);
            }
        }

        return null;
    }
}
