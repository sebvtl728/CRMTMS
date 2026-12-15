<?php

namespace App\Modules\Finance\Public;

use App\Exceptions\UserFacingHttpException;
use App\Modules\Core\Companies\Company;
use App\Modules\Core\Users\User;
use App\Modules\Crm\Public\Fiches;
use App\Modules\Finance\Funders\FunderProfiles;
use App\Modules\Finance\Invoices\FreeInvoices;
use App\Modules\Finance\Invoices\Invoice;
use App\Modules\Finance\Invoices\InvoiceAccess;
use App\Modules\Finance\Invoices\InvoiceLine;
use App\Modules\Finance\Invoices\InvoiceStatus;
use App\Modules\Finance\Invoices\InvoiceTotals;
use App\Modules\Finance\Payments\Balances;
use App\Modules\Finance\Permissions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The invoices of a public commitment (Marches M4), for the module that
 * computes them: a draft of origin « commitment » (no dossier, free lines
 * that record what they settle: match_key, match_quantity), a credit note
 * of an amount, what the validated pieces settle, the pieces of a
 * commitment and whether some quantities are covered. Finance keeps the
 * piece (number, frozen PDF, journal, immutability); it never reads the
 * tables of Marches.
 */
final class CommitmentInvoices
{
    public const RHYTHM = 'commitment';

    public const DRAFT_OPEN = 'Un brouillon est déjà ouvert pour cette facturation : ouvrez-le ou supprimez-le.';

    public const NOT_ALL = 'Facturer un marché exige de voir toutes les factures (périmètre « Tout »).';

    public const OVER_CREDIT = 'L\'avoir dépasse ce qui reste de la facture.';

    public function __construct(private readonly Fiches $fiches) {}

    /**
     * @param  array<string, mixed>  $header  commitment_id, company_id, recipient_id (organisation), buyer_reference, service_code, commitment_label, period_from, period_to, draft_key
     * @param  list<array<string, mixed>>  $lines  label, description, quantity (decimal string), unit, unit_price_cents, vat_rate, match_key, match_quantity, cotraitant_id
     * @return array{id: string, url: string}
     *
     * @throws UserFacingHttpException 403 without finance.invoices.manage on « Tout »
     * @throws ValidationException
     */
    public function draft(User $by, array $header, array $lines): array
    {
        if (! InvoiceAccess::all($by, Permissions::MANAGE)) {
            throw new UserFacingHttpException(403, self::NOT_ALL);
        }
        $commitment = (string) ($header['commitment_id'] ?? '');
        $recipient = $this->fiches->organisation((string) ($header['recipient_id'] ?? ''));
        if ($recipient === null) {
            throw ValidationException::withMessages(['recipient_id' => FreeInvoices::NO_RECIPIENT]);
        }
        $company = is_string($header['company_id'] ?? null) ? Company::query()->find($header['company_id']) : null;
        if ($company === null) {
            throw ValidationException::withMessages(['company_id' => FreeInvoices::NO_COMPANY]);
        }
        $values = FreeInvoices::header($header, true);
        // The service code of a buyer that deposits on Chorus Pro (Finance › Financeurs), unless given.
        if ($values['service_code'] === null) {
            $profile = FunderProfiles::of($recipient['id']);
            $values['service_code'] = $profile !== null && $profile->chorus_pro ? $profile->chorus_service_code : null;
        }
        $key = (string) ($header['draft_key'] ?? '');
        if (! Str::isUuid($commitment) || $key === '') {
            throw ValidationException::withMessages(['commitment_id' => 'Engagement inconnu.']);
        }

        return DB::transaction(function () use ($by, $commitment, $recipient, $company, $values, $key, $header, $lines): array {
            if (Invoice::query()->where('commitment_id', $commitment)->where('draft_key', $key)->where('status', InvoiceStatus::Draft)->exists()) {
                throw ValidationException::withMessages(['draft_key' => self::DRAFT_OPEN]);
            }
            $invoice = Invoice::query()->create([
                ...$values,
                'company_id' => $company->id, 'kind' => Invoice::INVOICE, 'origin' => Invoice::ORIGIN_COMMITMENT,
                'commitment_id' => $commitment, 'commitment_label' => self::label($header['commitment_label'] ?? null), 'draft_key' => $key,
                'recipient_type' => 'organisation', 'recipient_id' => $recipient['id'],
                'rhythm' => self::RHYTHM, 'basis' => self::RHYTHM,
                'created_by' => $by->id, 'updated_by' => $by->id,
            ]);
            $exempt = InvoiceTotals::exempt($invoice, $company);
            foreach ($lines as $position => $line) {
                $quantity = (string) $line['quantity'];
                $price = (int) $line['unit_price_cents'];
                InvoiceLine::query()->create([
                    'invoice_id' => $invoice->id, 'position' => $position, 'kind' => InvoiceLine::FREE,
                    'label' => mb_substr((string) $line['label'], 0, 255), 'description' => $line['description'] ?? null,
                    'quantity' => $quantity, 'unit' => $line['unit'] ?? null, 'unit_price_cents' => $price,
                    'vat_rate' => InvoiceTotals::rateFor($exempt, null, isset($line['vat_rate']) ? (string) $line['vat_rate'] : null),
                    'total_ht_cents' => InvoiceTotals::line($quantity, $price),
                    'match_key' => $line['match_key'] ?? null, 'match_quantity' => isset($line['match_quantity']) ? (int) $line['match_quantity'] : null,
                    'cotraitant_id' => $line['cotraitant_id'] ?? null,
                ]);
            }
            InvoiceTotals::apply($invoice, $company);
            $invoice->save();

            return ['id' => $invoice->id, 'url' => '/finance/invoices/'.$invoice->id];
        });
    }

    /**
     * A credit-note draft of $amountCents HT on a validated commitment
     * invoice (the balance of a market below its instalments), one line at
     * the rate of the invoice's first line, within what is left of it.
     *
     * @return array{id: string, url: string}
     *
     * @throws UserFacingHttpException 403, 409 not a validated commitment invoice
     * @throws ValidationException beyond what is left of the invoice
     */
    public function creditDraft(User $by, string $invoiceId, int $amountCents, string $label): array
    {
        if (! InvoiceAccess::all($by, Permissions::MANAGE)) {
            throw new UserFacingHttpException(403, self::NOT_ALL);
        }

        return DB::transaction(function () use ($by, $invoiceId, $amountCents, $label): array {
            $invoice = Invoice::query()->lockForUpdate()->findOrFail($invoiceId);
            if ($invoice->origin !== Invoice::ORIGIN_COMMITMENT || $invoice->kind !== Invoice::INVOICE || $invoice->isDraft()) {
                throw new UserFacingHttpException(409, 'Seule une facture de marché validée reçoit un avoir.');
            }
            $credited = (int) Invoice::query()->where('corrected_invoice_id', $invoice->id)->sum('total_ht_cents');
            if ($amountCents <= 0 || $amountCents > $invoice->total_ht_cents + $credited) {
                throw ValidationException::withMessages(['amount' => self::OVER_CREDIT]);
            }
            $rate = (string) (InvoiceLine::query()->where('invoice_id', $invoice->id)->orderBy('position')->value('vat_rate') ?? '0.00');
            $credit = Invoice::query()->create([
                'company_id' => $invoice->company_id, 'kind' => Invoice::CREDIT_NOTE, 'origin' => Invoice::ORIGIN_COMMITMENT,
                'commitment_id' => $invoice->commitment_id, 'commitment_label' => $invoice->commitment_label,
                'recipient_type' => $invoice->recipient_type, 'recipient_id' => $invoice->recipient_id,
                'period_from' => $invoice->period_from, 'period_to' => $invoice->period_to,
                'rhythm' => self::RHYTHM, 'basis' => self::RHYTHM, 'corrected_invoice_id' => $invoice->id,
                'buyer_reference' => $invoice->buyer_reference, 'service_code' => $invoice->service_code,
                'created_by' => $by->id, 'updated_by' => $by->id,
            ]);
            InvoiceLine::query()->create([
                'invoice_id' => $credit->id, 'position' => 0, 'kind' => InvoiceLine::FREE, 'label' => mb_substr($label, 0, 255),
                'quantity' => '1', 'unit' => 'forfait', 'unit_price_cents' => -$amountCents, 'vat_rate' => $rate, 'total_ht_cents' => -$amountCents,
            ]);
            InvoiceTotals::apply($credit, Company::withTrashed()->findOrFail($credit->company_id));
            $credit->save();

            return ['id' => $credit->id, 'url' => '/finance/invoices/'.$credit->id];
        });
    }

    /**
     * What the validated pieces of the commitments settle per match key
     * (minutes or places; credit notes deducted, drafts never), one query.
     *
     * @param  list<string>  $commitmentIds
     * @return array<string, array<string, int>> commitment id => match key => quantity
     */
    public static function settled(array $commitmentIds): array
    {
        if ($commitmentIds === []) {
            return [];
        }
        $rows = DB::table('invoice_lines as l')->join('invoices as i', 'i.id', '=', 'l.invoice_id')
            ->whereIn('i.commitment_id', $commitmentIds)->whereIn('i.status', InvoiceStatus::values(InvoiceStatus::ISSUED))
            ->whereNotNull('l.match_key')
            ->groupBy('i.commitment_id', 'l.match_key')
            ->select('i.commitment_id', 'l.match_key')->selectRaw('coalesce(sum(l.match_quantity), 0) as quantity')
            ->get();
        $settled = [];
        foreach ($rows as $row) {
            $settled[(string) $row->commitment_id][(string) $row->match_key] = (int) $row->quantity;
        }

        return $settled;
    }

    /**
     * The fundings already invoiced on their dossier (issued dossier pieces to
     * the funder, net of their credit notes, above zero): a market must not
     * bill them again until the dossier invoice is credited (spec M4 § 5.2).
     * One query.
     *
     * @param  list<string>  $fundingIds
     * @return array<string, int> funding id => net HT cents
     */
    public static function dossierBilled(array $fundingIds): array
    {
        $ids = array_values(array_unique(array_filter($fundingIds, fn (string $id) => Str::isUuid($id))));
        if ($ids === []) {
            return [];
        }

        return Invoice::query()->where('origin', Invoice::ORIGIN_DOSSIER)->whereIn('funding_id', $ids)
            ->whereIn('status', InvoiceStatus::values(InvoiceStatus::ISSUED))
            ->groupBy('funding_id')->havingRaw('sum(total_ht_cents) > 0')
            ->selectRaw('funding_id, sum(total_ht_cents) as net')->pluck('net', 'funding_id')
            ->map(fn ($net) => (int) $net)->all();
    }

    /**
     * The dossiers among $dossierIds that validated dossier invoices still
     * invoice (net of their credit notes): a session of a Marchés « session »
     * lot must not take them over (spec 2026-12-15, no double billing).
     *
     * @param  list<string>  $dossierIds
     * @return list<string>
     */
    public static function dossiersInvoiced(array $dossierIds): array
    {
        $ids = array_values(array_unique(array_filter($dossierIds, fn (string $id) => Str::isUuid($id))));
        if ($ids === []) {
            return [];
        }

        return Invoice::query()->where('origin', Invoice::ORIGIN_DOSSIER)->whereIn('dossier_id', $ids)
            ->whereIn('status', InvoiceStatus::values(InvoiceStatus::ISSUED))
            ->groupBy('dossier_id')->havingRaw('sum(total_ht_cents) > 0')
            ->pluck('dossier_id')->map(fn ($id) => (string) $id)->values()->all();
    }

    /** $user may read the amounts of every invoice (lecture « Tout »). */
    public static function canRead(User $user): bool
    {
        return InvoiceAccess::all($user, Permissions::VIEW);
    }

    /** $user may draft a commitment invoice (gestion « Tout », comme une facture libre). */
    public static function canDraft(User $user): bool
    {
        return InvoiceAccess::all($user, Permissions::MANAGE);
    }

    /**
     * The pieces of the commitments, oldest first (two queries).
     *
     * @param  list<string>  $commitmentIds
     * @return array<string, list<array{id: string, number: ?string, kind: string, status: string, total_ht_cents: int, total_ttc_cents: int, issued_on: ?string, period_from: ?string, period_to: ?string, draft_key: ?string, corrected_invoice_id: ?string, label: ?string, remaining_cents: ?int, url: string}>>
     */
    public static function documents(array $commitmentIds): array
    {
        if ($commitmentIds === []) {
            return [];
        }
        $invoices = Invoice::query()->whereIn('commitment_id', $commitmentIds)->orderBy('created_at')->orderBy('id')->get();
        $balances = Balances::of($invoices->pluck('id')->all());
        $documents = [];
        foreach ($invoices as $invoice) {
            $documents[(string) $invoice->commitment_id][] = [
                'id' => $invoice->id,
                'number' => $invoice->number,
                'kind' => $invoice->kind,
                'status' => $invoice->status->value,
                'total_ht_cents' => $invoice->total_ht_cents,
                'total_ttc_cents' => $invoice->total_ttc_cents,
                'issued_on' => $invoice->issued_on?->toDateString(),
                'label' => $invoice->commitment_label,
                'period_from' => $invoice->period_from?->toDateString(),
                'period_to' => $invoice->period_to?->toDateString(),
                'draft_key' => $invoice->draft_key,
                'corrected_invoice_id' => $invoice->corrected_invoice_id,
                'remaining_cents' => isset($balances[$invoice->id]) ? $balances[$invoice->id]['remaining_cents'] : null,
                'url' => '/finance/invoices/'.$invoice->id,
            ];
        }

        return $documents;
    }

    /**
     * Whether a validated piece of the commitment still settles some of
     * these keys (net of its credit notes): a link or a mode no longer
     * changes then.
     *
     * @param  list<string>|null  $matchKeys  null: any key
     */
    public static function coversFunding(string $commitmentId, ?array $matchKeys = null): bool
    {
        foreach (self::settled([$commitmentId])[$commitmentId] ?? [] as $key => $quantity) {
            if ($quantity > 0 && ($matchKeys === null || in_array($key, $matchKeys, true))) {
                return true;
            }
        }

        return false;
    }

    private static function label(mixed $label): ?string
    {
        return is_string($label) && trim($label) !== '' ? mb_substr(trim($label), 0, 200) : null;
    }
}
