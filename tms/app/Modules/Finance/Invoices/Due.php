<?php

namespace App\Modules\Finance\Invoices;

use App\Modules\Core\Users\User;
use App\Modules\Crm\Public\Fiches;
use App\Modules\Finance\Billing\BillingCalculator;
use App\Modules\Finance\Billing\CutOff;
use App\Modules\Finance\Billing\Shares;
use App\Modules\Finance\Permissions;
use App\Modules\Finance\Plans\BillingPlans;
use App\Modules\Sessions\Public\Billing;
use Carbon\CarbonImmutable;

/**
 * What is due on a dossier, per recipient (spec 0.9 § 4.3 step 4, § 4.5,
 * § 4 bis 2–6): the share of each recipient cumulated up to a cut-off
 * (BillingCalculator) minus what was already invoiced to it (Ledger), per
 * component (training, dédit, absences). Positive: an invoice to prepare;
 * negative: a credit note on the recipient's most recent validated invoice
 * with something left to credit, within what is left of it (the rest:
 * « unsettled_cents », proposed again once it is validated), from the
 * company of that invoice to its recipient (company_id, recipient). A share
 * billed outside the TMS never gets a row: a mention « Part réglée par
 * <financeur> » on the contractor's.
 *
 * Cut-offs, oldest first (each recipient gets the first one where
 * something is due, from its latest invoiced cut-off on - a late change of
 * an invoiced period gives a complement or a credit note):
 *  - « end »: today (Paris), ready once the training is over and closed;
 *  - « monthly »: each month of the sessions up to the current one, ready
 *    while closed, one draft per month;
 *  - « schedule »: each instalment due by today, the last one cut today
 *    (the regularisation at the realised hours waits for the end).
 *
 * The first cut-off not ready stops the search; a dossier with nothing due
 * is shown « bientôt à facturer » with its reason, never as due.
 *
 * @phpstan-type Cut array{cut: CutOff, key: string, month: ?string, from: string, to: string, label: string}
 */
final class Due
{
    public const DEDIT_LABEL = 'Dédit - non imputable sur les fonds de la formation professionnelle';

    public const ABSENCES_LABEL = 'Absences non justifiées - non imputables sur les fonds de la formation professionnelle';

    public const NOTHING_TO_CORRECT = 'À régulariser : aucune facture à corriger';

    public const RHYTHMS = [
        BillingPlans::END => 'Fin de formation',
        BillingPlans::MONTHLY => 'Mensuel',
        BillingPlans::SCHEDULE => 'Échéancier',
    ];

    private const COMPONENTS = [InvoiceLine::TRAINING => 'training_cents', InvoiceLine::DEDIT => 'dedit_cents', InvoiceLine::ABSENCES => 'absences_cents'];

    public function __construct(
        private readonly BillingPlans $plans,
        private readonly Fiches $fiches,
    ) {}

    public static function today(): string
    {
        return CarbonImmutable::now('Europe/Paris')->toDateString();
    }

    /**
     * The due rows and the dossiers « bientôt à facturer » of the dossiers
     * $user reaches by finance.invoices.view (and its scope), ordered by
     * dossier number. Filters: company_id, das_id, responsible_user_id;
     * month (« 2026-09 »): the rows whose period ends in that month.
     *
     * @param  array{company_id?: ?string, das_id?: ?string, responsible_user_id?: ?string, month?: ?string}  $filters
     * @return array{rows: list<array<string, mixed>>, soon: list<array<string, mixed>>}
     */
    public function forUser(User $user, array $filters = []): array
    {
        $scope = [
            'company_id' => $filters['company_id'] ?? null,
            'das_id' => $filters['das_id'] ?? null,
            'responsible_user_id' => $filters['responsible_user_id'] ?? null,
        ];
        $started = Billing::dossiersFor($user, [...$scope, 'started_by' => self::today()], Permissions::VIEW)
            ->toBase()->pluck('id')->map(fn ($id) => (string) $id)->all();
        // Cancelled or settled dossiers already invoiced: a credit note or a complement may be due.
        $invoiced = Invoice::query()->whereIn('status', InvoiceStatus::values(InvoiceStatus::ISSUED))
            ->whereIn('dossier_id', Billing::dossiersFor($user, $scope, Permissions::VIEW))
            ->distinct()->pluck('dossier_id')->map(fn ($id) => (string) $id)->all();
        $numbers = Billing::numbers(array_values(array_unique([...$started, ...$invoiced])));
        uasort($numbers, fn (array $a, array $b) => $a['number'] <=> $b['number']);
        $ids = array_map('strval', array_keys($numbers));

        $month = $filters['month'] ?? null;
        $rows = [];
        $soon = [];
        $batch = new DueBatch($ids, $this->plans, $this->fiches);
        foreach ($ids as $id) {
            $due = $this->compute($id, $batch);
            foreach ($due['rows'] as $row) {
                if ($month === null || substr($row['period']['to'], 0, 7) === $month) {
                    $rows[] = $row;
                }
            }
            array_push($soon, ...$due['soon']);
        }

        return ['rows' => $rows, 'soon' => $soon];
    }

    /**
     * @return array{rows: list<array<string, mixed>>, soon: list<array<string, mixed>>}
     */
    public function forDossier(string $dossierId): array
    {
        return $this->compute($dossierId, new DueBatch([$dossierId], $this->plans, $this->fiches));
    }

    /**
     * @return array{rows: list<array<string, mixed>>, soon: list<array<string, mixed>>}
     */
    private function compute(string $dossierId, DueBatch $batch): array
    {
        $dossier = $batch->dossiers[strtolower($dossierId)] ?? null;
        // Trashed, or invoiced as a whole by a market (Marches « session » lots): nothing here, never a credit note.
        if ($dossier === null || $dossier['trashed'] || ($dossier['market_billed'] ?? null) !== null) {
            return ['rows' => [], 'soon' => []];
        }
        $ledger = $batch->ledgers[$dossierId];
        $cancelled = $dossier['status'] === 'cancelled';
        if ($cancelled && ! $ledger->issued) {
            return ['rows' => [], 'soon' => []];
        }
        $plan = $batch->plans[$dossierId];
        $today = self::today();
        // A dossier cancelled after an invoice: what was done, today (a credit note or a complement).
        if ($cancelled) {
            $plan = [...$plan, 'rhythm' => BillingPlans::END];
        }
        $cuts = $cancelled ? [self::cancelledCut($dossier, $today)] : self::cuts($dossier, $plan, $today);

        // A funding invoiced from a public commitment (Marches M4): out of the dossier, never a credit note.
        $market = [];
        foreach ($dossier['fundings'] as $f) {
            if (($f['market_billed'] ?? null) !== null) {
                $market['funding:'.$f['id']] = (string) $f['market_billed'];
            }
        }

        $found = [];
        $reason = null;
        if ($cuts === [] && $plan['rhythm'] === BillingPlans::SCHEDULE) {
            $reason = BillingCalculator::NOT_DUE;
        }
        /** @var array<string, array{enrolments: list<array<string, mixed>>, sessions: list<array<string, mixed>>}> $hours */
        $hours = [];
        foreach ($cuts as $cut) {
            $hours[$cut['month'] ?? ''] ??= $batch->hours($dossierId, $cut['month']);
            $shares = BillingCalculator::cumulative($dossier, $hours[$cut['month'] ?? ''], $plan, $plan['absences'], $cut['cut']);
            if (! $shares->ready) {
                $reason = $shares->reason;

                break;
            }
            foreach ($this->recipientsAt($shares, $ledger) as $key => $recipient) {
                if (isset($market[$key]) || isset($found[$key]) || ($ledger->lastCut[$key] ?? '') > $cut['key']) {
                    continue;
                }
                $components = [];
                foreach (self::COMPONENTS as $component => $field) {
                    // A share billed outside the TMS (its funding type marked so after an invoice): 0 here, a credit note at most.
                    $share = ($shares->byRecipient[$key]['external'] ?? false) ? 0 : (int) ($shares->byRecipient[$key][$field] ?? 0);
                    $invoiced = $ledger->invoiced($key, $component);
                    $components[$component] = ['share' => $share, 'invoiced' => $invoiced, 'due' => $share - $invoiced];
                }
                if (array_filter(array_column($components, 'due')) !== []) {
                    $found[$key] = [$recipient, $cut, $shares, $components];
                }
            }
        }

        $labels = self::labels($dossier, $ledger, $batch);
        $head = [
            'id' => $dossier['id'],
            'number' => $dossier['number'],
            'url' => '/dossiers/'.$dossier['id'],
            'contractor' => $labels[$dossier['contractor']['type'].':'.$dossier['contractor']['id']] ?? '-',
        ];
        $rows = [];
        foreach ($found as $key => [$recipient, $cut, $shares, $components]) {
            $rows[] = $this->row($dossier, $plan, $head, $key, $recipient, $cut, $shares, $components, $ledger, $labels, $market);
        }
        usort($rows, fn (array $a, array $b) => [$a['recipient']['role'] === 'funder', $a['cut_off']] <=> [$b['recipient']['role'] === 'funder', $b['cut_off']]);

        $soon = $rows === [] && $reason !== null ? [[
            'key' => $dossier['id'],
            'dossier' => $head,
            'rhythm' => $plan['rhythm'],
            'rhythm_label' => self::RHYTHMS[$plan['rhythm']],
            'reason' => $reason,
            // A month to close: the sessions where it is closed (« Présences et émargement »).
            'sessions' => $reason === BillingCalculator::MONTH_NOT_CLOSED ? array_map(fn (array $s) => [
                'label' => $s['label'],
                'url' => '/sessions/'.$s['id'].'?etape=suivi',
            ], $dossier['sessions']) : [],
        ]] : [];

        return ['rows' => $rows, 'soon' => $soon];
    }

    /**
     * The recipients at a cut-off: the shares not billed outside the TMS,
     * then those met on invoices only (a funding no longer agreed or
     * deleted: its share is 0, a credit note is due).
     *
     * @return array<string, array{role: string, type: string, id: string, funding_id: ?string}>
     */
    private function recipientsAt(Shares $shares, Ledger $ledger): array
    {
        $recipients = [];
        foreach ($shares->byRecipient as $key => $share) {
            if (! $share['external']) {
                $r = $share['recipient'];
                $recipients[$key] = ['role' => $r['type'], 'type' => $r['fiche_type'], 'id' => $r['id'], 'funding_id' => $r['funding_id'] ?? null];
            }
        }

        return $recipients + $ledger->recipients;
    }

    /**
     * @param  array<string, mixed>  $dossier
     * @param  array<string, mixed>  $plan
     * @param  array<string, mixed>  $head
     * @param  array{role: string, type: string, id: string, funding_id: ?string}  $recipient
     * @param  Cut  $cut
     * @param  array<string, array{share: int, invoiced: int, due: int}>  $components
     * @param  array<string, string>  $labels
     * @param  array<string, string>  $market  recipient key => mention, the fundings invoiced from a commitment
     * @return array<string, mixed>
     */
    private function row(array $dossier, array $plan, array $head, string $key, array $recipient, array $cut, Shares $shares, array $components, Ledger $ledger, array $labels, array $market = []): array
    {
        $total = array_sum(array_column($components, 'due'));
        $kind = $total < 0 ? Invoice::CREDIT_NOTE : Invoice::INVOICE;
        $draft = $ledger->drafts[$key][$kind] ?? null;
        $linesById = array_column($dossier['lines'], null, 'id');

        $lines = $this->trainingLines($dossier, $shares, $key, $components[InvoiceLine::TRAINING]['due'], $ledger, $cut, $labels);
        if ($components[InvoiceLine::DEDIT]['due'] !== 0) {
            $lines[] = self::line(InvoiceLine::DEDIT, self::DEDIT_LABEL, $components[InvoiceLine::DEDIT]['due']);
        }
        if ($components[InvoiceLine::ABSENCES]['due'] !== 0) {
            $lines[] = self::line(InvoiceLine::ABSENCES, self::ABSENCES_LABEL, $components[InvoiceLine::ABSENCES]['due']);
        }
        if ($key === Invoice::CONTRACTOR) {
            foreach ($shares->byRecipient as $shareKey => $share) {
                if ($share['external'] && $share['training_cents'] > 0) {
                    $funder = $labels[$share['recipient']['fiche_type'].':'.$share['recipient']['id']] ?? '-';
                    $mention = isset($market[$shareKey]) ? 'Facturé au marché : '.$market[$shareKey].' ('.$funder.')' : 'Part réglée par '.$funder;
                    $lines[] = [...self::line(InvoiceLine::MENTION, $mention, 0), 'funding_id' => $share['recipient']['funding_id'] ?? null];
                }
            }
        }

        // A credit note corrects one invoice, within what is left of it (the most recent one with
        // something left): beyond, the rest stays « à régulariser », proposed again on the next one.
        $unsettled = 0;
        $corrected = null;
        if ($kind === Invoice::CREDIT_NOTE) {
            $creditable = $ledger->creditable($key);
            $corrected = $creditable['invoice'] ?? null;
            if ($creditable !== null && -$total > $creditable['capacity']) {
                $lines = self::capCredit($lines, $creditable['capacity']);
                $unsettled = $total - array_sum(array_column($lines, 'total_ht_cents'));
                $total -= $unsettled;
            }
            // Issued by the company of the invoice it corrects, to its recipient (the dossier's may have changed since).
            if ($corrected !== null) {
                $recipient = [...$recipient, 'type' => $corrected->recipient_type, 'id' => $corrected->recipient_id];
            }
        }

        return [
            'key' => $dossier['id'].'|'.$key,
            'dossier' => $head,
            'recipient_key' => $key,
            'recipient' => [...$recipient, 'label' => $labels[$recipient['type'].':'.$recipient['id']] ?? '-'],
            'rhythm' => $plan['rhythm'],
            'rhythm_label' => self::RHYTHMS[$plan['rhythm']],
            'basis' => $plan['basis'],
            'cut_off' => $cut['key'],
            'period' => ['from' => $cut['from'], 'to' => $cut['to'], 'label' => $cut['label']],
            'kind' => $kind,
            // « Facture d'acompte »: an instalment before the last one, or a funder's advance.
            'advance' => $kind === Invoice::INVOICE && ($shares->byRecipient[$key]['advance'] ?? false),
            'company_id' => $corrected->company_id ?? $dossier['company_id'],
            'total_cents' => $total,
            'components' => $components,
            'lines' => $lines,
            'split' => array_map(fn (array $s, string $k) => [
                'label' => $labels[$s['recipient']['fiche_type'].':'.$s['recipient']['id']] ?? '-',
                'role' => $s['recipient']['type'],
                'training_cents' => $s['training_cents'],
                'external' => $s['external'],
                'market_billed' => $market[$k] ?? null,
            ], $shares->byRecipient, array_keys($shares->byRecipient)),
            'detail' => array_map(fn (array $d) => [
                ...$d,
                'line_label' => $linesById[$d['line_id']]['label'] ?? '-',
                'trainee' => $d['enrolment_id'] === null ? null : ($labels['trainee:'.$d['enrolment_id']] ?? null),
            ], $shares->detail),
            'modified_cents' => $ledger->modified[$key] ?? 0,
            'draft' => $draft === null ? null : ['id' => $draft->id, 'url' => '/finance/invoices/'.$draft->id],
            'corrected_invoice_id' => $corrected?->id,
            // Nothing to prepare: a credit note with no validated invoice left to correct.
            'preparable' => $kind === Invoice::INVOICE || $corrected !== null,
            'blocked_reason' => $kind === Invoice::CREDIT_NOTE && $corrected === null ? self::NOTHING_TO_CORRECT : null,
            // The part of a negative due left for a later credit note (on another invoice).
            'unsettled_cents' => $unsettled,
        ];
    }

    /**
     * The training lines due to the recipient, one per line of the dossier:
     * each recipient's share spread over the dossier's lines (a funding
     * targeted on a line or a trainee: that line; else in proportion of
     * what each line bills; the contractor: what the funders leave of each
     * line), minus what each line already invoiced to it; the sum is the
     * training due exactly.
     *
     * @param  array<string, mixed>  $dossier
     * @param  Cut  $cut
     * @param  array<string, string>  $labels
     * @return list<array<string, mixed>>
     */
    private function trainingLines(array $dossier, Shares $shares, string $key, int $due, Ledger $ledger, array $cut, array $labels): array
    {
        if ($due === 0) {
            return [];
        }
        $lineAmounts = [];
        foreach ($dossier['lines'] as $line) {
            $lineAmounts[$line['id']] = 0;
        }
        foreach ($shares->detail as $d) {
            $lineAmounts[$d['line_id']] = ($lineAmounts[$d['line_id']] ?? 0) + $d['amount_cents'];
        }
        $fundings = array_column($dossier['fundings'], null, 'id');
        $enrolments = array_column($dossier['enrolments'], null, 'id');

        $allocs = [];
        $taken = array_fill_keys(array_keys($lineAmounts), 0);
        foreach ($shares->byRecipient as $k => $share) {
            if ($k === Invoice::CONTRACTOR) {
                continue;
            }
            $funding = $fundings[$share['recipient']['funding_id'] ?? ''] ?? null;
            $target = match (true) {
                $funding !== null && $funding['enrolment_id'] !== null => [($enrolments[$funding['enrolment_id']]['line_id'] ?? '') => 1],
                $funding !== null && $funding['line_id'] !== null => [$funding['line_id'] => 1],
                default => $lineAmounts,
            };
            $allocs[$k] = self::allocate($share['training_cents'], $target);
            foreach ($allocs[$k] as $lineId => $cents) {
                $taken[$lineId] = ($taken[$lineId] ?? 0) + $cents;
            }
        }
        if (isset($shares->byRecipient[Invoice::CONTRACTOR])) {
            $left = [];
            foreach ($lineAmounts as $lineId => $amount) {
                $left[$lineId] = max(0, $amount - ($taken[$lineId] ?? 0));
            }
            $allocs[Invoice::CONTRACTOR] = self::allocate($shares->byRecipient[Invoice::CONTRACTOR]['training_cents'], array_sum($left) > 0 ? $left : $lineAmounts);
        }

        $cumulated = $allocs[$key] ?? [];
        $invoiced = $ledger->perLine[$key] ?? [];
        $perLine = [];
        foreach (array_unique([...array_keys($cumulated), ...array_keys($invoiced)]) as $lineId) {
            $perLine[(string) $lineId] = ($cumulated[$lineId] ?? 0) - ($invoiced[$lineId] ?? 0);
        }
        // Lines invoiced without a reference (never by the drafts) or rounding: the training due exactly.
        $gap = $due - array_sum($perLine);
        if ($gap !== 0) {
            $first = array_key_first(array_filter($perLine)) ?? array_key_first($perLine) ?? (string) array_key_first($lineAmounts);
            $perLine[$first] = ($perLine[$first] ?? 0) + $gap;
        }

        $funding = $fundings[substr($key, strlen('funding:'))] ?? null;
        $lines = [];
        foreach ($dossier['lines'] as $line) {
            $cents = $perLine[$line['id']] ?? 0;
            if ($cents === 0) {
                continue;
            }
            $details = array_values(array_filter($shares->detail, fn (array $d) => $d['line_id'] === $line['id']
                && ($funding === null || $funding['enrolment_id'] === null || $d['enrolment_id'] === $funding['enrolment_id'])));
            $planned = array_filter(array_column($details, 'planned'), fn ($v) => $v !== null);
            $realised = array_filter(array_column($details, 'realised'), fn ($v) => $v !== null);
            $hours = $planned === [] ? null : [array_sum($realised), array_sum($planned)];

            $label = $line['label'].' - '.$cut['label'];
            if ($hours !== null) {
                $label .= ' - '.self::hours($hours[0]).' réalisées / '.self::hours($hours[1]).' prévues';
            }
            $trainees = $key === Invoice::CONTRACTOR ? [] : array_values(array_filter(array_map(
                fn (array $d) => $d['enrolment_id'] === null ? null : ($labels['trainee:'.$d['enrolment_id']] ?? null), $details)));

            $lines[] = [
                ...self::line(InvoiceLine::TRAINING, $label, $cents),
                'description' => $trainees === [] ? null : 'Stagiaires : '.implode(', ', $trainees),
                'planned_minutes' => $hours[1] ?? null,
                'realised_minutes' => $hours[0] ?? null,
                'dossier_line_id' => $line['id'],
                'enrolment_id' => $funding['enrolment_id'] ?? null,
                'funding_id' => $funding['id'] ?? null,
            ];
        }

        return $lines;
    }

    /**
     * The lines of a credit note given back within $capacity (cents > 0):
     * positive lines kept, negative ones taken in order until the credit
     * reaches −$capacity; a line brought to 0 goes (a mention stays).
     *
     * @param  list<array<string, mixed>>  $lines
     * @return list<array<string, mixed>>
     */
    private static function capCredit(array $lines, int $capacity): array
    {
        $budget = $capacity + array_sum(array_filter(array_column($lines, 'total_ht_cents'), fn (int $c) => $c > 0));
        $capped = [];
        foreach ($lines as $line) {
            if ($line['total_ht_cents'] < 0) {
                $amount = max($line['total_ht_cents'], -$budget);
                $budget += $amount;
                if ($amount === 0) {
                    continue;
                }
                $line = [...$line, 'quantity' => '1.00', 'unit_price_cents' => $amount, 'total_ht_cents' => $amount];
            }
            $capped[] = $line;
        }

        return $capped;
    }

    /**
     * @return array<string, mixed>
     */
    private static function line(string $component, string $label, int $cents): array
    {
        return [
            'kind' => InvoiceLine::COMPUTED, 'component' => $component, 'label' => $label, 'description' => null,
            'quantity' => '1.00', 'unit' => 'forfait', 'unit_price_cents' => $cents, 'total_ht_cents' => $cents,
            'planned_minutes' => null, 'realised_minutes' => null, 'dossier_line_id' => null, 'enrolment_id' => null, 'funding_id' => null,
        ];
    }

    /**
     * $cents spread in proportion of $weights (largest remainders, exact sum).
     *
     * @param  array<string, int>  $weights
     * @return array<string, int>
     */
    private static function allocate(int $cents, array $weights): array
    {
        $weights = array_map(fn (int $w) => max(0, $w), $weights);
        $total = array_sum($weights);
        if ($weights === []) {
            return [];
        }
        if ($total === 0) {
            return [(string) array_key_first($weights) => $cents];
        }
        $out = [];
        $rest = [];
        foreach ($weights as $id => $weight) {
            $product = $cents * $weight;
            $out[(string) $id] = intdiv($product, $total);
            $rest[(string) $id] = abs($product % $total);
        }
        $left = $cents - array_sum($out);
        arsort($rest);
        foreach (array_keys($rest) as $id) {
            if ($left === 0) {
                break;
            }
            $out[$id] += $left > 0 ? 1 : -1;
            $left += $left > 0 ? -1 : 1;
        }

        return $out;
    }

    /** 540 → « 9 h », 750 → « 12 h 30 ». */
    public static function hours(int $minutes): string
    {
        $h = intdiv($minutes, 60);
        $m = $minutes % 60;

        return $m === 0 ? "{$h} h" : sprintf('%d h %02d', $h, $m);
    }

    /**
     * The cut-offs of the plan up to today, oldest first.
     *
     * @param  array<string, mixed>  $dossier
     * @param  array<string, mixed>  $plan
     * @return list<Cut>
     */
    private static function cuts(array $dossier, array $plan, string $today): array
    {
        $sessions = array_values(array_filter($dossier['sessions'], fn (array $s) => $s['status'] !== 'cancelled'));
        if ($sessions === []) {
            return [];
        }
        $start = min(array_column($sessions, 'starts_on'));
        $end = max(array_column($sessions, 'ends_on'));
        $whole = ['from' => $start, 'to' => $end, 'label' => self::period($start, $end)];

        if ($plan['rhythm'] === BillingPlans::MONTHLY) {
            $cuts = [];
            $last = min(substr($end, 0, 7), substr($today, 0, 7));
            for ($month = substr($start, 0, 7); $month <= $last; $month = CarbonImmutable::parse($month.'-01')->addMonth()->format('Y-m')) {
                $cut = CutOff::month($month);
                $cuts[] = ['cut' => $cut, 'key' => $month, 'month' => $month, 'from' => $month.'-01', 'to' => $cut->date,
                    'label' => CarbonImmutable::parse($month.'-01')->locale('fr')->translatedFormat('F Y')];
            }

            return $cuts;
        }

        if ($plan['rhythm'] === BillingPlans::SCHEDULE) {
            $cuts = [];
            $percent = 0;
            foreach ($plan['schedule'] as $instalment) {
                if ($instalment['due_on'] > $today) {
                    break;
                }
                $percent += (int) $instalment['percent'];
                $cuts[] = $percent < 100
                    ? ['cut' => CutOff::on($instalment['due_on']), 'key' => $instalment['due_on'], 'month' => null,
                        'from' => $start, 'to' => $instalment['due_on'], 'label' => self::period($start, $instalment['due_on'])]
                    : ['cut' => CutOff::on($today), 'key' => $today, 'month' => null, ...$whole];
            }

            return $cuts;
        }

        return [['cut' => CutOff::on($today), 'key' => $today, 'month' => null, ...$whole]];
    }

    /**
     * The cut-off of a dossier cancelled after an invoice: today, over the
     * dates of its sessions (cancelled ones included).
     *
     * @param  array<string, mixed>  $dossier
     * @return Cut
     */
    private static function cancelledCut(array $dossier, string $today): array
    {
        $from = $dossier['sessions'] === [] ? $today : min(array_column($dossier['sessions'], 'starts_on'));
        $to = $dossier['sessions'] === [] ? $today : max(array_column($dossier['sessions'], 'ends_on'));

        return ['cut' => CutOff::on($today), 'key' => $today, 'month' => null, 'from' => $from, 'to' => $to, 'label' => self::period($from, $to)];
    }

    /** « du 01/09/2026 au 30/09/2026 » */
    private static function period(string $from, string $to): string
    {
        $day = fn (string $d) => CarbonImmutable::parse($d)->format('d/m/Y');

        return 'du '.$day($from).' au '.$day($to);
    }

    /**
     * The fiches whose label a dossier's rows show, by type: its contractor
     * and funders, the recipients of its invoices and its trainees.
     *
     * @param  array<string, mixed>  $dossier
     * @return array<string, list<string>>
     */
    public static function labelSubjects(array $dossier, Ledger $ledger): array
    {
        $fiches = [$dossier['contractor']['type'] => [$dossier['contractor']['id']]];
        foreach ($dossier['fundings'] as $f) {
            $fiches[$f['funder']['type']][] = $f['funder']['id'];
        }
        foreach ($ledger->recipients as $r) {
            $fiches[$r['type']][] = $r['id'];
        }
        // The recipients of the invoices a credit note may correct.
        foreach ($ledger->invoices as $invoices) {
            foreach ($invoices as $invoice) {
                $fiches[$invoice->recipient_type][] = $invoice->recipient_id;
            }
        }
        $fiches['person'] = [...$fiches['person'] ?? [], ...array_column($dossier['enrolments'], 'person_id')];

        return array_map(fn (array $ids) => array_values(array_unique(array_map('strval', $ids))), $fiches);
    }

    /**
     * Names keyed « organisation:<id> », « person:<id> » (the recipients,
     * the contractor and the funders) and « trainee:<enrolment id> ».
     *
     * @param  array<string, mixed>  $dossier
     * @return array<string, string>
     */
    private static function labels(array $dossier, Ledger $ledger, DueBatch $batch): array
    {
        $fiches = self::labelSubjects($dossier, $ledger);
        $names = array_intersect_key($batch->persons, array_flip($fiches['person'] ?? []));
        $organisations = array_intersect_key($batch->organisations, array_flip($fiches['organisation'] ?? []));

        $labels = [];
        foreach ($organisations as $id => $o) {
            $labels['organisation:'.$id] = $o['label'];
        }
        foreach ($names as $id => $p) {
            $labels['person:'.$id] = $p['label'];
        }
        foreach ($dossier['enrolments'] as $e) {
            if (isset($names[$e['person_id']])) {
                $labels['trainee:'.$e['id']] = $names[$e['person_id']]['label'];
            }
        }

        return $labels;
    }
}
