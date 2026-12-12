<?php

namespace App\Modules\Marches\Billing;

use App\Modules\Core\Companies\Company;
use App\Modules\Core\Users\User;
use App\Modules\Finance\Public\CommitmentInvoices;
use App\Modules\Marches\Commitments\PublicCommitment;
use App\Modules\Marches\MarchesVisibility;
use App\Modules\Marches\Money;
use App\Modules\Marches\Permissions;
use Brick\Math\BigDecimal;

/**
 * The « Facturation » section of a commitment page (spec M4 § 5.9): the
 * mode, the pieces (amounts only to who reads every invoice), what may be
 * billed, the schedule and the warnings of the quantities. Bounded queries
 * whatever the number of pieces.
 */
final class BillingView
{
    private const ACTIONS = ['lot_hours' => ['period', 'places'], 'per_place' => ['places'], 'schedule' => ['installment', 'balance']];

    /** @return array<string, mixed> */
    public static function for(PublicCommitment $commitment, User $user): array
    {
        $mode = CommitmentBilling::mode($commitment);
        $read = CommitmentInvoices::canRead($user);
        $documents = CommitmentInvoices::documents([$commitment->id])[$commitment->id] ?? [];
        $installments = $mode === 'schedule' ? $commitment->installments()->get() : collect();
        $invoiced = $installments->isEmpty() ? [] : array_flip(InstallmentWriter::invoiced($commitment, $installments->keyBy('id')->all()));
        $warnings = in_array($mode, ['lot_hours', 'per_place'], true) ? BillableQuantities::forCommitment($commitment, null)['warnings'] : [];

        return [
            'mode' => $mode,
            'company_id' => $commitment->company_id,
            'companies' => Company::query()->orderByDesc('is_default')->orderBy('name')->get(['id', 'name'])
                ->map(fn (Company $c) => ['value' => $c->id, 'label' => $c->name])->values()->all(),
            'can_bill' => MarchesVisibility::allows($user, Permissions::MANAGE, $commitment) && CommitmentInvoices::canDraft($user),
            'amounts_visible' => $read,
            'actions' => self::ACTIONS[$mode] ?? [],
            'documents' => array_map(fn (array $d) => [
                'id' => $d['id'],
                'number' => $d['number'],
                'kind' => $d['kind'],
                'status' => $d['status'],
                'issued_on' => $d['issued_on'],
                'label' => $d['label'],
                'total_ht' => $read ? Money::display($d['total_ht_cents']) : null,
                'remaining' => $read && $d['remaining_cents'] !== null ? Money::display($d['remaining_cents']) : null,
                'url' => $read ? $d['url'] : null,
            ], $documents),
            'installments' => $installments->map(fn (Installment $i) => [
                'id' => $i->id,
                'label' => $i->label,
                'due_on' => $i->due_on->toDateString(),
                'amount' => $i->amount === null ? null : str_replace('.', ',', (string) BigDecimal::ofUnscaledValue($i->amount, 2)),
                'percent' => $i->percent === null ? null : str_replace('.', ',', (string) $i->percent),
                'amount_label' => ($cents = $i->amountCents($commitment)) === null ? null : Money::display($cents),
                'invoiced' => isset($invoiced[$i->id]),
            ])->values()->all(),
            'max_amount_set' => $commitment->maxAmountCents() !== null,
            'warnings' => $warnings,
        ];
    }
}
