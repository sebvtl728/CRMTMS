<?php

namespace App\Modules\Finance\Public;

use App\Modules\Core\Access\Scopes;
use App\Modules\Core\References\ReferenceItem;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Core\Users\User;
use App\Modules\Crm\Public\DashboardIndicators;
use App\Modules\Crm\Public\RevenueColumns;
use App\Modules\Finance\Invoices\Invoice;
use App\Modules\Finance\Invoices\InvoiceAccess;
use App\Modules\Finance\Invoices\InvoiceStatus;
use App\Modules\Finance\Permissions;
use App\Modules\Sessions\Public\Billing;
use App\Modules\Sessions\Public\DossierDas;
use Brick\Math\BigInteger;

/**
 * « CA facturé »: the invoiced revenue, next to the signed revenue of the
 * CRM. Issued invoices (validated or sent; never a draft) minus the issued
 * credit notes (their lines are negative: a plain sum), HT, in integer
 * cents, by month of the issue day (already a Paris day) and by DAS: the DAS
 * of the dossier line of an invoice line, else the DAS of the dossier; an
 * invoice without dossier (free, market) has none (key NO_DAS).
 *
 * Scope: finance.invoices.view, as the list of the invoices
 * (InvoiceAccess::scope, trashed dossiers included; free invoices on
 * « Tout » only); 403 without the right. Declared to the CRM dashboards
 * (card) and to the « Chiffre d'affaires » page (column) by boot().
 */
final class InvoicedRevenue
{
    public const INDICATOR = 'finance.invoiced_revenue';

    public const COLUMN = 'finance.invoiced';

    /** Key of what has no DAS (invoices without dossier, dossier without DAS). */
    public const NO_DAS = '';

    /**
     * $from and $to: Paris days (Y-m-d), both included. Filters: das (one
     * DAS id), responsible (the dossiers of that responsible user only).
     *
     * @param  array{das?: string|null, responsible?: string|null}  $filters
     * @return array{total_cents: int, by_month: array<string, int>, by_das: array<string, int>}
     */
    public static function between(User $user, string $from, string $to, array $filters = []): array
    {
        abort_if(Scopes::of($user, Permissions::VIEW) === null, 403);
        $responsible = $filters['responsible'] ?? null;

        $rows = InvoiceAccess::scope(Invoice::query(), $user, Permissions::VIEW, ['with_trashed' => true])
            ->join('invoice_lines', 'invoice_lines.invoice_id', '=', 'invoices.id')
            ->whereIn('invoices.status', InvoiceStatus::values(InvoiceStatus::ISSUED))
            ->whereBetween('invoices.issued_on', [$from, $to])
            ->when($responsible, fn ($q, string $id) => $q->whereIn('invoices.dossier_id',
                Billing::dossiersFor($user, ['responsible_user_id' => $id, 'with_trashed' => true], Permissions::VIEW)))
            ->toBase()
            ->groupBy('invoices.dossier_id', 'invoice_lines.dossier_line_id')
            ->groupByRaw("to_char(invoices.issued_on, 'YYYY-MM')")
            ->selectRaw("invoices.dossier_id, invoice_lines.dossier_line_id, to_char(invoices.issued_on, 'YYYY-MM') as month, sum(invoice_lines.total_ht_cents) as cents")
            ->get();

        $das = DossierDas::of(
            $rows->pluck('dossier_id')->filter()->map(fn ($id) => (string) $id)->values()->all(),
            $rows->pluck('dossier_line_id')->filter()->map(fn ($id) => (string) $id)->values()->all(),
        );

        $total = BigInteger::zero();
        $byMonth = [];
        $byDas = [];
        foreach ($rows as $row) {
            $key = ($row->dossier_line_id !== null ? $das['by_line'][(string) $row->dossier_line_id] ?? null : null)
                ?? ($row->dossier_id !== null ? $das['by_dossier'][(string) $row->dossier_id] ?? null : null)
                ?? self::NO_DAS;
            if (($filters['das'] ?? null) !== null && $key !== $filters['das']) {
                continue;
            }
            $cents = BigInteger::of((string) $row->cents);
            $total = $total->plus($cents);
            $byMonth[(string) $row->month] = ($byMonth[(string) $row->month] ?? BigInteger::zero())->plus($cents);
            $byDas[$key] = ($byDas[$key] ?? BigInteger::zero())->plus($cents);
        }
        ksort($byMonth);

        return [
            'total_cents' => $total->toInt(),
            'by_month' => array_map(fn (BigInteger $c) => $c->toInt(), $byMonth),
            'by_das' => array_map(fn (BigInteger $c) => $c->toInt(), $byDas),
        ];
    }

    /** The list of the invoices issued between two Paris days. */
    public static function listUrl(string $from, string $to): string
    {
        return route('finance.invoices.index', ['from' => $from, 'to' => $to]);
    }

    /**
     * The card of the CRM dashboards: the total of the period, broken down
     * by DAS (in the order of the reference list, « Sans DAS » last).
     *
     * @param  array<string, string|null>  $filters
     * @return array{value: int, unit: string, breakdown: list<array{label: string, value: int}>|null, note: string|null}
     */
    public static function card(array $filters, User $user): array
    {
        $result = self::between($user, (string) $filters['from'], (string) $filters['to'], ['das' => $filters['das'] ?? null, 'responsible' => $filters['responsible'] ?? null]);

        return [
            'value' => $result['total_cents'],
            'unit' => 'cents',
            'breakdown' => ($filters['das'] ?? null) !== null || $result['by_das'] === [] ? null : self::byDasLabels($result['by_das']),
            'note' => ($filters['target'] ?? null) !== null ? 'Le filtre « Cible » ne s\'applique pas au CA facturé.' : null,
        ];
    }

    /**
     * @param  array<string, int>  $byDas
     * @return list<array{label: string, value: int}>
     */
    private static function byDasLabels(array $byDas): array
    {
        $rows = [];
        $items = ReferenceItem::query()->where('list', ReferenceList::Das)->whereKey(array_keys(array_diff_key($byDas, [self::NO_DAS => 0])))
            ->orderBy('position')->orderBy('label')->get(['id', 'label']);
        foreach ($items as $item) {
            $rows[] = ['label' => (string) $item->label, 'value' => $byDas[(string) $item->getKey()]];
        }
        if (isset($byDas[self::NO_DAS])) {
            $rows[] = ['label' => 'Sans DAS', 'value' => $byDas[self::NO_DAS]];
        }

        return $rows;
    }

    /** Declares the card and the column (FinanceServiceProvider::boot). */
    public static function register(): void
    {
        DashboardIndicators::define(self::INDICATOR, DashboardIndicators::MONTH, 'CA facturé',
            'Factures validées ou envoyées moins les avoirs, HT, par jour d\'émission (périmètre de « Consulter les factures »)',
            Permissions::VIEW, fn (array $filters, User $user): array => self::card($filters, $user),
            fn (array $filters): string => self::listUrl((string) $filters['from'], (string) $filters['to']));

        RevenueColumns::register(self::COLUMN, 'Facturé', Permissions::VIEW,
            fn (User $user, string $from, string $to): array => self::between($user, $from, $to)['by_das'],
            fn (string $from, string $to): string => self::listUrl($from, $to));
    }
}
