<?php

namespace App\Modules\Marches\Billing;

use App\Modules\Core\References\ReferenceItem;
use App\Modules\Core\Users\User;
use App\Modules\Crm\Public\Fiches;
use App\Modules\Finance\Public\CommitmentInvoices;
use App\Modules\Marches\Commitments\CommitmentLot;
use App\Modules\Marches\Commitments\PublicCommitment;
use App\Modules\Marches\Orders\OrderSessions;
use App\Modules\Marches\SessionLots\SessionDues;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Invoicing a commitment from its page (spec M4 § 5): what Marches
 * computes, Finance keeps (CommitmentInvoices). One draft per lot for a
 * period (hour lots) or the places (place and flat lots), one per
 * instalment, one for the balance (or credit notes on the instalments
 * when it is negative). The Chorus reference is the order number when all
 * the lines are of one session with an order, else the market number.
 * Under a lock of the commitment; the commitment's company is required.
 */
final class CommitmentBilling
{
    public const KINDS = ['period', 'places', 'installment', 'balance'];

    public const PER_DOSSIER = 'Cet engagement se facture par dossier.';

    public const NO_COMPANY = 'Choisissez la société qui facture ce marché.';

    public const NOTHING = 'Rien à facturer pour le moment.';

    public const DRAFTS_OPEN = 'Des brouillons de cet engagement sont ouverts : validez-les ou supprimez-les avant de facturer le solde.';

    public const BALANCE_OPEN = 'Un brouillon de solde est ouvert pour cet engagement : validez-le ou supprimez-le d\'abord.';

    private const MONTHS = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];

    public function __construct(private readonly CommitmentInvoices $invoices) {}

    /** The billing mode of the commitment (meta.billing), null when none is chosen. */
    public static function mode(PublicCommitment $commitment): ?string
    {
        $meta = $commitment->billing_mode_id === null ? null : ReferenceItem::withTrashed()->whereKey($commitment->billing_mode_id)->value('meta');

        return is_array($meta) && is_string($meta['billing'] ?? null) ? $meta['billing'] : null;
    }

    /**
     * What a draft would hold, nothing written.
     *
     * @param  array<string, mixed>  $input  kind, from/to (period), installment_id (installment)
     * @return array{invoices: list<array{draft_key: string, label: string, period_from: string, period_to: string, buyer_reference: ?string, recipient_id: string, recipient_label: string, total_ht_cents: int, lines: list<array<string, mixed>>}>, credits: list<array{invoice_id: string, amount_cents: int}>, warnings: list<string>}
     *
     * @throws ValidationException
     */
    public function preview(PublicCommitment $commitment, array $input): array
    {
        $kind = (string) ($input['kind'] ?? '');
        if (! in_array($kind, self::KINDS, true)) {
            throw ValidationException::withMessages(['kind' => 'Choisissez ce qu\'il faut facturer.']);
        }
        $mode = self::mode($commitment);
        if ($mode === null || $mode === 'dossier') {
            throw ValidationException::withMessages(['kind' => self::PER_DOSSIER]);
        }

        $preview = match ($kind) {
            'period' => $this->quantities($commitment, 'hour', ...self::period($input)),
            'places' => $this->quantities($commitment, 'place', null, null),
            'installment' => $this->installment($commitment, (string) ($input['installment_id'] ?? '')),
            'balance' => $this->balance($commitment),
        };
        // Instalments and balance go to the buyer (spec 2026-12-15 § 5 bis 1).
        $buyer = (string) $commitment->buyer_organisation_id;
        if (collect($preview['invoices'])->contains(fn (array $i) => ! isset($i['recipient_id']))) {
            $label = app(Fiches::class)->organisationLabels([$buyer])[$buyer]['label'] ?? '-';
            foreach ($preview['invoices'] as $i => $invoice) {
                $preview['invoices'][$i] += ['recipient_id' => $buyer, 'recipient_label' => $label];
            }
        }

        return $preview;
    }

    /**
     * The drafts (or credit-note drafts) of the preview.
     *
     * @param  array<string, mixed>  $input
     * @return list<array{id: string, url: string}>
     *
     * @throws ValidationException
     */
    public function draft(PublicCommitment $commitment, array $input, User $by): array
    {
        return DB::transaction(function () use ($commitment, $input, $by): array {
            $commitment = PublicCommitment::query()->lockForUpdate()->findOrFail($commitment->id);
            self::ensureNoConflictingDraft($commitment, (string) ($input['kind'] ?? ''));
            $preview = $this->preview($commitment, $input);
            if ($commitment->company_id === null) {
                throw ValidationException::withMessages(['company_id' => self::NO_COMPANY]);
            }
            if ($preview['invoices'] === [] && $preview['credits'] === []) {
                // Say why: the warnings of the computation (pending funding, open month, balance reached…).
                throw ValidationException::withMessages(['kind' => trim(self::NOTHING.' '.implode(' ', $preview['warnings']))]);
            }
            $made = [];
            foreach ($preview['invoices'] as $invoice) {
                $made[] = $this->invoices->draft($by, [
                    'commitment_id' => $commitment->id, 'company_id' => $commitment->company_id, 'recipient_id' => $invoice['recipient_id'],
                    'buyer_reference' => $invoice['buyer_reference'], 'commitment_label' => $invoice['label'],
                    'period_from' => $invoice['period_from'], 'period_to' => $invoice['period_to'], 'draft_key' => $invoice['draft_key'],
                ], $invoice['lines']);
            }
            foreach ($preview['credits'] as $credit) {
                $made[] = $this->invoices->creditDraft($by, $credit['invoice_id'], $credit['amount_cents'], 'Solde du marché : régularisation');
            }

            return $made;
        });
    }

    /**
     * The balance reads what is issued: it waits for every open draft, and no
     * instalment is drafted while a balance (or its credit notes) is open, so
     * two drafts never both count the same money (under the commitment lock).
     *
     * @throws ValidationException
     */
    private static function ensureNoConflictingDraft(PublicCommitment $commitment, string $kind): void
    {
        if (! in_array($kind, ['balance', 'installment'], true)) {
            return;
        }
        $drafts = array_filter(CommitmentInvoices::documents([$commitment->id])[$commitment->id] ?? [], fn (array $d) => $d['status'] === 'draft');
        if ($kind === 'balance' && $drafts !== []) {
            throw ValidationException::withMessages(['kind' => self::DRAFTS_OPEN]);
        }
        foreach ($drafts as $d) {
            if ($d['draft_key'] === 'balance' || $d['kind'] === 'credit_note') {
                throw ValidationException::withMessages(['kind' => self::BALANCE_OPEN]);
            }
        }
    }

    /**
     * Drafts of the quantities due: hour lots (a period) or place and flat lots.
     *
     * @return array{invoices: list<array<string, mixed>>, credits: list<array{invoice_id: string, amount_cents: int}>, warnings: list<string>}
     */
    private function quantities(PublicCommitment $commitment, string $family, ?string $from, ?string $to): array
    {
        $today = CarbonImmutable::now('Europe/Paris');
        $due = BillableQuantities::forCommitment($commitment, $to);
        $lots = CommitmentLot::query()->where('commitment_id', $commitment->id)->orderBy('position')->get()->keyBy('id');
        // The order of each session: its number (Chorus reference) and the funder invoiced in place of the buyer.
        $sessionIds = [];
        foreach ($due['lots'] as $rows) {
            foreach ($rows as $row) {
                if ($row['session_id'] !== null) {
                    $sessionIds[] = $row['session_id'];
                }
            }
        }
        $orders = OrderSessions::orderOfSessions(array_values(array_unique($sessionIds)));
        $buyer = (string) $commitment->buyer_organisation_id;
        $recipientOf = fn (?string $sessionId): string => $sessionId === null ? $buyer : (string) ($orders[$sessionId]->bill_to_organisation_id ?? $buyer);
        $warnings = $due['warnings'];
        $groups = [];
        $carried = $family === 'hour' && $from !== null ? self::carriedFrom($commitment, $from, array_keys($due['lots'])) : [];
        foreach ($due['lots'] as $lotId => $rows) {
            $lot = $lots[$lotId];
            $price = (int) $lot->unitPriceCents();
            foreach ($rows as $row) {
                $hours = $row['unit'] === 'hour';
                if (($family === 'hour') !== $hours || $row['due_quantity'] === 0) {
                    continue;
                }
                // Hours or places gone down since the last invoice: a positive quantity at a negative price (Finance takes positive quantities only).
                $sign = $row['due_quantity'] < 0 ? -1 : 1;
                $magnitude = abs($row['due_quantity']);
                $quantity = $hours ? (string) BigDecimal::of($magnitude)->dividedBy(60, 2, RoundingMode::HalfUp) : $magnitude.'.00';
                $unitPrice = $row['unit'] === 'cancellation' ? (int) ($row['unit_price_cents'] ?? 0) : $price;
                $count = count($row['trainees']);
                $line = [
                    'label' => $row['unit'] === 'cancellation'
                        ? 'Indemnité d\'annulation ('.SessionDues::rateLabel((string) $lot->cancellation_rate).') – '.$row['session_label']
                        : 'Lot '.$lot->number.' – '.$row['session_label'],
                    'description' => $row['unit'] === 'cancellation' ? 'Session annulée par le commanditaire' : $count.' stagiaire'.($count > 1 ? 's' : ''),
                    'quantity' => $quantity,
                    'unit' => match ($row['unit']) {
                        'hour' => 'heure', 'place' => 'place', 'session' => 'session', default => 'forfait'
                    },
                    'unit_price_cents' => $sign * $unitPrice,
                    'match_key' => $row['match_key'],
                    'match_quantity' => $row['due_quantity'],
                    'cotraitant_id' => null,
                    'total_ht_cents' => $sign * BigDecimal::of($quantity)->multipliedBy($unitPrice)->toScale(0, RoundingMode::HalfUp)->toInt(),
                ];
                $recipient = $recipientOf($row['session_id']);
                $groups[$lotId.'|'.$recipient]['lot'] = $lot;
                $groups[$lotId.'|'.$recipient]['recipient'] = $recipient;
                $groups[$lotId.'|'.$recipient]['lines'][] = $line;
                $groups[$lotId.'|'.$recipient]['sessions'][] = $row['session_id'];
            }
        }
        $labels = app(Fiches::class)->organisationLabels(array_values(array_unique(array_column($groups, 'recipient'))));
        $invoices = [];
        foreach ($groups as $group) {
            $lot = $group['lot'];
            $lines = $group['lines'];
            $total = array_sum(array_column($lines, 'total_ht_cents'));
            if ($total <= 0) {
                $warnings[] = "Lot {$lot->number} : les ".($family === 'hour' ? 'heures' : 'places').' ont baissé depuis la dernière facture, faites un avoir.';

                continue;
            }
            // The order number when every line comes from one same order, else the market reference.
            $numbers = array_values(array_unique(array_map(fn (?string $id) => $id === null ? null : ($orders[$id]->number ?? null), $group['sessions'])));
            $order = count($numbers) === 1 ? $numbers[0] : null;
            $suffix = $group['recipient'] === $buyer ? '' : ':to:'.$group['recipient'];
            // Hours of earlier months left unbilled are invoiced too: the period (label, annex) starts at the first of them.
            $lotFrom = $carried[$lot->id] ?? $from;
            $periodFrom = $lotFrom === null ? $commitment->starts_on->toDateString() : $lotFrom.'-01';
            $periodTo = $to === null ? $today->toDateString() : CarbonImmutable::parse($to.'-01')->endOfMonth()->toDateString();
            $invoices[] = [
                'draft_key' => ($family === 'hour' ? "period:{$lotFrom}:{$to}:lot:{$lot->id}" : "places:{$today->toDateString()}:lot:{$lot->id}").$suffix,
                'label' => self::label($commitment, $lot, $family === 'hour' ? self::monthsLabel((string) $lotFrom, (string) $to) : null),
                'period_from' => $periodFrom,
                'period_to' => $periodTo,
                'buyer_reference' => $order ?? $commitment->reference,
                'recipient_id' => $group['recipient'],
                'recipient_label' => $labels[$group['recipient']]['label'] ?? '-',
                'total_ht_cents' => $total,
                'lines' => $lines,
            ];
        }

        return ['invoices' => $invoices, 'credits' => [], 'warnings' => array_values(array_unique($warnings))];
    }

    /** @return array{invoices: list<array<string, mixed>>, credits: list<array{invoice_id: string, amount_cents: int}>, warnings: list<string>} */
    private function installment(PublicCommitment $commitment, string $id): array
    {
        $installment = $commitment->installments()->find($id) ?? throw ValidationException::withMessages(['installment_id' => 'Échéance inconnue.']);
        if (InstallmentWriter::invoiced($commitment, [$installment->id => $installment]) !== []) {
            throw ValidationException::withMessages(['installment_id' => 'Cette échéance est déjà facturée.']);
        }
        $amount = $installment->amountCents($commitment) ?? throw ValidationException::withMessages(['installment_id' => InstallmentWriter::NO_MAX]);
        $day = $installment->due_on->toDateString();

        return ['invoices' => [[
            'draft_key' => $installment->draftKey(),
            'label' => self::label($commitment, null, $installment->label),
            'period_from' => $day, 'period_to' => $day,
            'buyer_reference' => $commitment->reference,
            'total_ht_cents' => $amount,
            'lines' => [['label' => $installment->label, 'description' => null, 'quantity' => '1', 'unit' => 'forfait', 'unit_price_cents' => $amount,
                'match_key' => null, 'match_quantity' => null, 'cotraitant_id' => null, 'total_ht_cents' => $amount]],
        ]], 'credits' => [], 'warnings' => []];
    }

    /**
     * The balance: what was consumed (capped at the maximum amount) minus
     * what the schedule invoiced; negative: credit notes on the instalment
     * invoices, the most recent first, each within what is left of it.
     *
     * @return array{invoices: list<array<string, mixed>>, credits: list<array{invoice_id: string, amount_cents: int}>, warnings: list<string>}
     */
    private function balance(PublicCommitment $commitment): array
    {
        ['amount' => $consumed, 'warnings' => $warnings] = self::consumed($commitment);
        $max = $commitment->maxAmountCents();
        if ($max !== null) {
            $consumed = min($consumed, $max);
        }
        $documents = array_values(array_filter(CommitmentInvoices::documents([$commitment->id])[$commitment->id] ?? [],
            fn (array $d) => $d['status'] !== 'draft'));
        $billed = array_sum(array_column($documents, 'total_ht_cents'));
        $balance = $consumed - $billed;
        $today = CarbonImmutable::now('Europe/Paris')->toDateString();
        if ($balance > 0) {
            return ['invoices' => [[
                'draft_key' => 'balance',
                'label' => self::label($commitment, null, 'solde'),
                'period_from' => $commitment->starts_on->toDateString(), 'period_to' => $today,
                'buyer_reference' => $commitment->reference,
                'total_ht_cents' => $balance,
                'lines' => [['label' => 'Solde du marché', 'description' => null, 'quantity' => '1', 'unit' => 'forfait', 'unit_price_cents' => $balance,
                    'match_key' => null, 'match_quantity' => null, 'cotraitant_id' => null, 'total_ht_cents' => $balance]],
            ]], 'credits' => [], 'warnings' => $warnings];
        }
        if ($balance === 0) {
            $warnings[] = 'Le solde est nul : tout le consommé est déjà facturé.';
        }
        $credits = [];
        $left = -$balance;
        foreach (array_reverse($documents) as $d) {
            if ($left <= 0 || $d['kind'] !== 'invoice') {
                continue;
            }
            $room = $d['total_ht_cents'] - self::creditedOn($d['id']);
            $amount = min($left, $room);
            if ($amount > 0) {
                $credits[] = ['invoice_id' => $d['id'], 'amount_cents' => $amount];
                $left -= $amount;
            }
        }

        return ['invoices' => [], 'credits' => $credits, 'warnings' => $warnings];
    }

    /**
     * What the commitment consumed, by the rules of M4 (§ 5.6): the hours of
     * the closed months and the places entered (first realised hour) of the
     * agreed fundings not invoiced on their dossier, a flat lot once, each
     * at the price of its lot; a lot without price counts 0 and is signalled.
     *
     * @return array{amount: int, warnings: list<string>}
     */
    private static function consumed(PublicCommitment $commitment): array
    {
        $due = BillableQuantities::forCommitment($commitment, null);
        $prices = CommitmentLot::query()->where('commitment_id', $commitment->id)->get()->mapWithKeys(fn (CommitmentLot $l) => [$l->id => (int) $l->unitPriceCents()])->all();
        $amount = 0;
        foreach ($due['lots'] as $lotId => $rows) {
            $minutes = 0;
            $units = 0;
            foreach ($rows as $row) {
                $quantity = $row['due_quantity'] + $row['settled'];
                if ($row['unit'] === 'cancellation') {
                    // A cancellation fee at its own price (spec 2026-12-15 § 4.4).
                    $amount += max(0, $quantity) * (int) ($row['unit_price_cents'] ?? 0);

                    continue;
                }
                match ($row['unit']) {
                    'hour' => $minutes += $quantity,
                    'flat', 'session' => $units += min(1, max(0, $quantity)),
                    default => $units += $quantity,
                };
            }
            $price = $prices[$lotId] ?? 0;
            $amount += $units * $price + BigDecimal::of($minutes)->multipliedBy($price)->dividedBy(60, 0, RoundingMode::HalfUp)->toInt();
        }

        return ['amount' => $amount, 'warnings' => $due['warnings']];
    }

    private static function creditedOn(string $invoiceId): int
    {
        return -(int) DB::table('invoices')->where('corrected_invoice_id', $invoiceId)->whereIn('status', ['validated', 'sent'])->sum('total_ht_cents');
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{0: string, 1: string}
     */
    private static function period(array $input): array
    {
        $from = (string) ($input['from'] ?? '');
        $to = (string) ($input['to'] ?? '');
        if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $from) !== 1 || preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $to) !== 1 || $from > $to) {
            throw ValidationException::withMessages(['from' => 'Choisissez une période valide (mois de début et de fin).']);
        }
        if ($to > CarbonImmutable::now('Europe/Paris')->format('Y-m')) {
            throw ValidationException::withMessages(['to' => 'La période ne peut pas dépasser le mois en cours.']);
        }

        return [$from, $to];
    }

    /**
     * Per lot, the first month before $from whose closed hours are still due
     * (left unbilled or corrected since): walks back month by month from
     * $from to the start of the commitment, while the lot still has some.
     *
     * @param  list<string>  $lotIds
     * @return array<string, string> lot id => Y-m
     */
    private static function carriedFrom(PublicCommitment $commitment, string $from, array $lotIds): array
    {
        $start = $commitment->starts_on->format('Y-m');
        $pending = array_fill_keys($lotIds, true);
        $carried = [];
        $month = CarbonImmutable::parse($from.'-01');
        while ($pending !== []) {
            $month = $month->subMonth();
            if ($month->format('Y-m') < $start) {
                break;
            }
            $lots = BillableQuantities::forCommitment($commitment, $month->format('Y-m'))['lots'];
            foreach (array_keys($pending) as $lotId) {
                $due = array_filter($lots[$lotId] ?? [], fn (array $row) => $row['unit'] === 'hour' && $row['due_quantity'] !== 0);
                if ($due === []) {
                    unset($pending[$lotId]);
                } else {
                    $carried[$lotId] = $month->format('Y-m');
                }
            }
        }

        return $carried;
    }

    private static function label(PublicCommitment $commitment, ?CommitmentLot $lot, ?string $what): string
    {
        return implode(' – ', array_filter([
            'Marché n° '.($commitment->reference ?? $commitment->title),
            $lot === null ? null : 'lot '.$lot->number,
            $what,
        ]));
    }

    private static function monthsLabel(string $from, string $to): string
    {
        $name = fn (string $m) => self::MONTHS[(int) substr($m, 5, 2) - 1].' '.substr($m, 0, 4);

        return $from === $to ? $name($from) : $name($from).' à '.$name($to);
    }
}
