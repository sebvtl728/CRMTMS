<?php

namespace App\Modules\Marches\Billing;

use App\Modules\Core\Users\User;
use App\Modules\Finance\Public\CommitmentInvoices;
use App\Modules\Marches\Commitments\PublicCommitment;
use App\Modules\Marches\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * The schedule of a commitment (spec M4 § 5.6): replaced as a whole, each
 * instalment a label, a day and an amount or a percent; their sum within
 * the maximum amount, which is required. An instalment already invoiced
 * (a piece of its draft key not cancelled) keeps its amount and day.
 */
final class InstallmentWriter
{
    public const OVER_MAX = 'L\'échéancier dépasse le montant maximum de l\'engagement.';

    public const NO_MAX = 'Saisissez le montant maximum de l\'engagement pour un échéancier.';

    public const INVOICED = 'Cette échéance est déjà facturée : elle ne se modifie plus.';

    /**
     * @param  list<array<string, mixed>>  $rows  label, due_on, amount (« 1 200,50 ») or percent
     *
     * @throws ValidationException
     */
    public function save(PublicCommitment $commitment, array $rows, User $by): void
    {
        $max = $commitment->maxAmountCents();
        if ($max === null) {
            throw ValidationException::withMessages(['installments' => self::NO_MAX]);
        }
        $clean = [];
        foreach ($rows as $i => $row) {
            $amount = ($row['amount'] ?? null) === null || $row['amount'] === '' ? null : Money::normalise($row['amount']);
            $percent = ($row['percent'] ?? null) === null || $row['percent'] === '' ? null : str_replace(',', '.', (string) $row['percent']);
            Validator::make(['label' => $row['label'] ?? null, 'due_on' => $row['due_on'] ?? null, 'amount' => $amount, 'percent' => $percent], [
                'label' => ['required', 'string', 'max:120'],
                'due_on' => ['required', 'date_format:Y-m-d'],
                'amount' => ['nullable', 'required_without:percent', 'prohibits:percent', 'numeric', 'gt:0'],
                'percent' => ['nullable', 'numeric', 'gt:0', 'max:100', 'decimal:0,2'],
            ], [
                'label.required' => 'Indiquez le libellé de l\'échéance.',
                'due_on.required' => 'Indiquez la date de l\'échéance.',
                'date_format' => 'Date invalide.',
                'amount.required_without' => 'Indiquez un montant ou un pourcentage.',
                'amount.prohibits' => 'Indiquez un montant ou un pourcentage, pas les deux.',
                'numeric' => 'Valeur invalide.',
                'gt' => 'Valeur invalide.',
                'max' => 'Valeur invalide.',
                'decimal' => 'Valeur invalide.',
            ])->validate();
            $clean[] = ['id' => is_string($row['id'] ?? null) ? $row['id'] : null, 'label' => trim((string) $row['label']), 'due_on' => $row['due_on'],
                'amount' => $amount === null ? null : Money::cents($amount), 'percent' => $percent, 'position' => $i];
        }

        DB::transaction(function () use ($commitment, $clean, $max): void {
            PublicCommitment::query()->whereKey($commitment->id)->lockForUpdate()->first();
            $current = $commitment->installments()->get()->keyBy('id');
            $invoiced = self::invoiced($commitment, $current->all());
            $total = 0;
            foreach ($clean as $row) {
                $total += (new Installment(['amount' => $row['amount'], 'percent' => $row['percent']]))->amountCents($commitment) ?? 0;
            }
            if ($total > $max) {
                throw ValidationException::withMessages(['installments' => self::OVER_MAX]);
            }
            $kept = array_filter(array_column($clean, 'id'));
            foreach ($invoiced as $id) {
                $old = $current[$id];
                $new = collect($clean)->firstWhere('id', $id);
                $newCents = $new === null ? null : (new Installment(['amount' => $new['amount'], 'percent' => $new['percent']]))->amountCents($commitment);
                if ($new === null || $newCents !== $old->amountCents($commitment) || $new['due_on'] !== $old->due_on->toDateString()) {
                    throw ValidationException::withMessages(['installments' => self::INVOICED]);
                }
            }
            $commitment->installments()->whereNotIn('id', $kept)->get()->each->delete();
            foreach ($clean as $row) {
                $values = ['label' => $row['label'], 'due_on' => $row['due_on'], 'amount' => $row['amount'], 'percent' => $row['percent'], 'position' => $row['position']];
                $row['id'] !== null && $current->has($row['id'])
                    ? $current[$row['id']]->fill($values)->save()
                    : $commitment->installments()->create($values);
            }
        });
    }

    /**
     * The instalments of $installments invoiced (a validated piece of their draft key, not cancelled by credit notes).
     *
     * @param  array<string, Installment>  $installments
     * @return list<string>
     */
    public static function invoiced(PublicCommitment $commitment, array $installments): array
    {
        $documents = CommitmentInvoices::documents([$commitment->id])[$commitment->id] ?? [];
        // Net of the credit notes correcting it: an instalment whose invoice is fully credited is due again.
        $issued = array_filter($documents, fn (array $d) => $d['status'] !== 'draft');
        $credited = [];
        foreach ($issued as $d) {
            if ($d['kind'] === 'credit_note' && $d['corrected_invoice_id'] !== null) {
                $credited[$d['corrected_invoice_id']] = ($credited[$d['corrected_invoice_id']] ?? 0) + $d['total_ht_cents'];
            }
        }
        $billed = [];
        foreach ($issued as $d) {
            if ($d['kind'] === 'invoice' && is_string($d['draft_key']) && str_starts_with($d['draft_key'], 'installment:')
                && $d['total_ht_cents'] + ($credited[$d['id']] ?? 0) > 0) {
                $billed[substr($d['draft_key'], 12)] = true;
            }
        }

        return array_values(array_filter(array_keys($installments), fn (string $id) => isset($billed[$id])));
    }
}
