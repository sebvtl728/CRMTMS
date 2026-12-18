<?php

namespace App\Modules\Finance\Public;

use App\Exceptions\UserFacingHttpException;
use App\Modules\Core\Companies\Company;
use App\Modules\Core\Tenancy\TenantStorage;
use App\Modules\Core\Users\User;
use App\Modules\Finance\Billing\Dossiers;
use App\Modules\Finance\Invoices\Invoice;
use App\Modules\Finance\Invoices\InvoiceLine;
use App\Modules\Finance\Invoices\InvoicePdf;
use App\Modules\Finance\Invoices\InvoiceStatus;
use App\Modules\Finance\Invoices\InvoiceTotals;
use App\Modules\Finance\Invoices\InvoiceValidator;
use App\Modules\Finance\Permissions;
use App\Modules\Sessions\Public\Billing;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Instalment invoices of a dossier funding, for the module that follows the
 * funder's schedule (an OPCO, module Opco): a draft of origin « dossier »
 * to the funder, one free line per share, keyed by draft_key (one open
 * draft per instalment, several instalments at once), and what each key
 * has invoiced. Finance keeps the piece (number, PDF, journal).
 */
final class InstalmentInvoices
{
    public function __construct(private readonly InvoicePdf $pdf) {}

    public const DRAFT_OPEN = 'Un brouillon est déjà ouvert pour cette échéance.';

    public const NO_FUNDING = 'Financement inconnu sur ce dossier.';

    public const NOT_AGREED = 'Le financement n\'est pas accordé.';

    /**
     * @param  array<string, mixed>  $header  dossier_id, funding_id, draft_key (≤ 120), period_from, period_to
     * @param  list<array<string, mixed>>  $lines  label, description, unit_price_cents, match_key
     * @return array{id: string, url: string}
     *
     * @throws UserFacingHttpException 403 without finance.invoices.manage on the dossier ($by given)
     * @throws ValidationException
     */
    public function draft(?User $by, array $header, array $lines): array
    {
        $dossierId = (string) ($header['dossier_id'] ?? '');
        if ($by !== null && ! Billing::allows($by, Permissions::MANAGE, $dossierId)) {
            throw new UserFacingHttpException(403, 'Vous ne pouvez pas facturer ce dossier.');
        }
        $key = trim((string) ($header['draft_key'] ?? ''));
        if ($key === '' || mb_strlen($key) > 120) {
            throw ValidationException::withMessages(['draft_key' => 'Échéance inconnue.']);
        }

        return DB::transaction(function () use ($by, $dossierId, $header, $lines, $key): array {
            Billing::lockDossier($dossierId);
            $dossier = Dossiers::one($dossierId) ?? throw ValidationException::withMessages(['dossier_id' => 'Dossier inconnu.']);
            $funding = null;
            foreach ($dossier['fundings'] as $f) {
                if ((string) $f['id'] === (string) ($header['funding_id'] ?? '')) {
                    $funding = $f;
                }
            }
            if ($funding === null || $funding['funder']['id'] === null) {
                throw ValidationException::withMessages(['funding_id' => self::NO_FUNDING]);
            }
            if ($funding['status'] !== 'agreed') {
                throw ValidationException::withMessages(['funding_id' => self::NOT_AGREED]);
            }
            if (! is_string($funding['agreement_number']) || trim($funding['agreement_number']) === '') {
                throw ValidationException::withMessages(['funding_id' => InvoiceValidator::NO_AGREEMENT]);
            }
            if (Invoice::query()->where('dossier_id', $dossierId)->where('funding_id', $funding['id'])->where('draft_key', $key)
                ->where('status', InvoiceStatus::Draft)->exists()) {
                throw ValidationException::withMessages(['draft_key' => self::DRAFT_OPEN]);
            }
            $company = Company::withTrashed()->findOrFail($dossier['company_id']);
            $invoice = Invoice::query()->create([
                'company_id' => $company->id, 'kind' => Invoice::INVOICE, 'origin' => Invoice::ORIGIN_DOSSIER,
                'dossier_id' => $dossierId, 'funding_id' => $funding['id'], 'draft_key' => $key,
                'recipient_type' => $funding['funder']['type'], 'recipient_id' => $funding['funder']['id'],
                'period_from' => $header['period_from'] ?? null, 'period_to' => $header['period_to'] ?? null, 'cut_off' => null,
                'rhythm' => Invoice::RHYTHM_INSTALMENT, 'basis' => Invoice::RHYTHM_INSTALMENT,
                'created_by' => $by?->id, 'updated_by' => $by?->id,
            ]);
            $exempt = InvoiceTotals::exempt($invoice, $company);
            foreach ($lines as $position => $line) {
                $price = (int) $line['unit_price_cents'];
                InvoiceLine::query()->create([
                    'invoice_id' => $invoice->id, 'position' => $position, 'kind' => InvoiceLine::FREE,
                    'label' => mb_substr((string) $line['label'], 0, 255), 'description' => $line['description'] ?? null,
                    'quantity' => '1', 'unit' => 'forfait', 'unit_price_cents' => $price,
                    'vat_rate' => InvoiceTotals::rateFor($exempt, null, null),
                    'total_ht_cents' => InvoiceTotals::line('1', $price),
                    'match_key' => $line['match_key'] ?? null,
                ]);
            }
            InvoiceTotals::apply($invoice, $company);
            $invoice->save();

            return ['id' => $invoice->id, 'url' => '/finance/invoices/'.$invoice->id];
        });
    }

    /**
     * What each instalment key of the fundings has invoiced: the latest
     * piece per key (drafts included), its HT net of the validated credit
     * notes that correct it. Two queries.
     *
     * @param  list<string>  $fundingIds
     * @return array<string, array<string, array{invoice_id: string, status: string, number: ?string, net_ht_cents: int, total_ttc_cents: int}>>
     */
    public static function invoiced(array $fundingIds): array
    {
        $ids = array_values(array_unique(array_filter($fundingIds, fn (string $id) => Str::isUuid($id))));
        if ($ids === []) {
            return [];
        }
        $invoices = Invoice::query()->where('origin', Invoice::ORIGIN_DOSSIER)->where('kind', Invoice::INVOICE)
            ->whereIn('funding_id', $ids)->whereNotNull('draft_key')
            ->orderBy('created_at')->orderBy('id')
            ->get(['id', 'funding_id', 'draft_key', 'status', 'number', 'total_ht_cents', 'total_ttc_cents']);
        $credits = Invoice::query()->where('kind', Invoice::CREDIT_NOTE)->whereIn('corrected_invoice_id', $invoices->pluck('id')->all())
            ->whereIn('status', InvoiceStatus::values(InvoiceStatus::ISSUED))
            ->groupBy('corrected_invoice_id')->selectRaw('corrected_invoice_id, sum(total_ht_cents) as total')
            ->pluck('total', 'corrected_invoice_id');
        $result = [];
        foreach ($invoices as $invoice) {
            $result[(string) $invoice->funding_id][(string) $invoice->draft_key] = [
                'invoice_id' => $invoice->id,
                'status' => $invoice->status->value,
                'number' => $invoice->number,
                'net_ht_cents' => $invoice->total_ht_cents + (int) ($credits[$invoice->id] ?? 0),
                'total_ttc_cents' => $invoice->total_ttc_cents,
            ];
        }

        return $result;
    }

    /**
     * A validated (or sent) instalment invoice as it was frozen, null otherwise.
     *
     * @return array{id: string, number: string, issued_on: string, total_ttc_cents: int, company_id: string, recipient_id: string, funding_id: string, dossier_id: string, draft_key: string, lines: list<array{label: string, total_ht_cents: int, match_key: ?string}>}|null
     */
    public static function frozen(string $invoiceId): ?array
    {
        $invoice = Str::isUuid($invoiceId) ? Invoice::query()->find($invoiceId) : null;
        if ($invoice === null || ! $invoice->isInstalment() || $invoice->kind !== Invoice::INVOICE
            || ! in_array($invoice->status, InvoiceStatus::ISSUED, true) || $invoice->number === null || $invoice->issued_on === null) {
            return null;
        }

        return [
            'id' => $invoice->id,
            'number' => $invoice->number,
            'issued_on' => $invoice->issued_on->toDateString(),
            'total_ttc_cents' => $invoice->total_ttc_cents,
            'company_id' => $invoice->company_id,
            'recipient_id' => $invoice->recipient_id,
            'funding_id' => (string) $invoice->funding_id,
            'dossier_id' => (string) $invoice->dossier_id,
            'draft_key' => (string) $invoice->draft_key,
            'lines' => $invoice->lines()->orderBy('position')->get(['label', 'total_ht_cents', 'match_key'])
                ->map(fn (InvoiceLine $l) => ['label' => (string) $l->label, 'total_ht_cents' => (int) $l->total_ht_cents, 'match_key' => $l->match_key])->values()->all(),
        ];
    }

    /**
     * The archived PDF of a frozen instalment invoice, only when its SHA-256
     * still matches (never rendered again).
     *
     * @return array{bytes: string, file_name: string}|null
     */
    public function archive(string $invoiceId): ?array
    {
        if (self::frozen($invoiceId) === null) {
            return null;
        }
        $invoice = Invoice::query()->findOrFail($invoiceId);
        $path = $this->pdf->archived($invoice);
        $bytes = $path === null ? null : Storage::disk(TenantStorage::DISK)->get($path);
        if (! is_string($bytes) || $invoice->pdf_sha256 === null || ! hash_equals($invoice->pdf_sha256, hash('sha256', $bytes))) {
            return null;
        }

        return ['bytes' => $bytes, 'file_name' => InvoicePdf::fileName($invoice)];
    }
}
