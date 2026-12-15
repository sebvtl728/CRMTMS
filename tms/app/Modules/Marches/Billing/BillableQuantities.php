<?php

namespace App\Modules\Marches\Billing;

use App\Modules\Core\References\ReferenceItem;
use App\Modules\Finance\Public\CommitmentInvoices;
use App\Modules\Marches\Commitments\CommitmentLot;
use App\Modules\Marches\Commitments\PublicCommitment;
use App\Modules\Marches\Places\FundedEnrolments;
use App\Modules\Marches\SessionLots\SessionDues;
use App\Modules\Sessions\Public\RealisedHours;
use App\Modules\Sessions\Public\SessionLookup;
use Carbon\CarbonImmutable;

/**
 * What a commitment may invoice now (spec M4 § 5.3–5.5), per lot and
 * session: the trainees funded by the lot (FundedEnrolments) whose funding
 * is agreed, in the states that hold a place, priced by the unit of the lot
 * (meta.unit):
 *
 *  - hour: the realised minutes of the closed months up to $untilMonth,
 *    cumulated, minus what validated invoices settled (a correction after
 *    an invoice goes on the next one, negative when hours went down);
 *  - place: a trainee is due a whole place from his first realised minute
 *    (an abandon keeps it), minus the places settled;
 *  - flat: 1 per lot from the first entry.
 *
 * The match key (« lot:<id>:session:<id>:hours|places », « lot:<id>:flat »)
 * is what an invoice line settles: a quantity lowered by hand on a draft
 * still settles the computed quantity, never proposed again. Fundings not
 * agreed, months not closed and lots without price are left out and
 * reported in the warnings. A fixed number of queries whatever the number
 * of lots, sessions or trainees.
 *
 * @phpstan-type Row array{session_id: string|null, session_label: string, match_key: string, unit: 'hour'|'place'|'flat'|'session'|'cancellation', due_quantity: int, settled: int, unit_price_cents?: ?int, trainees: list<array{enrolment_id: string, minutes: int}>}
 */
final class BillableQuantities
{
    /**
     * @param  ?string  $untilMonth  « 2027-02 »; null: the current Paris month
     * @return array{lots: array<string, list<Row>>, warnings: list<string>}
     */
    public static function forCommitment(PublicCommitment $commitment, ?string $untilMonth): array
    {
        $month = $untilMonth ?? CarbonImmutable::now('Europe/Paris')->format('Y-m');
        $lots = CommitmentLot::query()->where('commitment_id', $commitment->id)->orderBy('position')->orderBy('id')
            ->get(['id', 'number', 'unit_price', 'pricing_unit_id', 'cancellation_rate']);
        $units = ReferenceItem::withTrashed()->whereKey($lots->pluck('pricing_unit_id')->filter()->unique()->values()->all())->get(['id', 'meta'])
            ->mapWithKeys(fn (ReferenceItem $i) => [$i->id => data_get($i->meta, 'unit')])->all();
        // « session » lots are billed per session (SessionDues): their trainees' fundings play no part.
        $sessionLots = $lots->filter(fn (CommitmentLot $l) => $l->pricing_unit_id !== null && ($units[$l->pricing_unit_id] ?? null) === 'session');
        $funded = array_diff_key(FundedEnrolments::forLots($lots->pluck('id')->all()), $sessionLots->keyBy('id')->all());

        $warnings = [];
        $pending = 0;
        $onDossier = 0;
        $agreed = [];
        // A funding already invoiced on its dossier is not billed again at the market until credited (§ 5.2).
        $dossierBilled = CommitmentInvoices::dossierBilled(array_values(array_unique(array_merge([], ...array_map(
            fn (array $enrolments) => array_column($enrolments, 'funding_id'), array_values($funded))))));
        foreach ($funded as $lotId => $enrolments) {
            foreach ($enrolments as $id => $e) {
                if (! in_array($e['status'], FundedEnrolments::ENTERED, true)) {
                    continue;
                }
                if (isset($dossierBilled[$e['funding_id']])) {
                    $onDossier++;
                } elseif ($e['agreed']) {
                    $agreed[$lotId][$id] = $e['session_id'];
                } else {
                    $pending++;
                }
            }
        }
        $ids = array_values(array_unique(array_merge([], ...array_map('array_keys', array_values($agreed)))));
        $closed = RealisedHours::cumulativeUntil($ids, $month, true);
        $realised = RealisedHours::cumulativeUntil($ids, $month, false);
        $settled = CommitmentInvoices::settled([$commitment->id])[$commitment->id] ?? [];
        $sessions = SessionLookup::many(array_values(array_unique(array_merge([], ...array_map('array_values', array_values($agreed))))));
        $label = fn (string $sessionId) => $sessions[$sessionId]['label'] ?? 'Session';

        if ($onDossier > 0) {
            $warnings[] = $onDossier === 1
                ? '1 stagiaire non facturé : financement déjà facturé sur son dossier (faites un avoir sur la facture du dossier).'
                : "{$onDossier} stagiaires non facturés : financement déjà facturé sur son dossier (faites un avoir sur la facture du dossier).";
        }
        if ($pending > 0) {
            $warnings[] = $pending === 1 ? '1 stagiaire non facturé : financement en attente.' : "{$pending} stagiaires non facturés : financement en attente.";
        }

        $result = [];
        $dues = SessionDues::forLots($sessionLots->pluck('id')->all(), $month);
        foreach ($lots as $lot) {
            $unit = $lot->pricing_unit_id === null ? null : ($units[$lot->pricing_unit_id] ?? null);
            if ($unit === 'session') {
                $rows = self::sessionRows($lot, $dues[$lot->id] ?? [], $settled, $warnings);
                if ($rows !== []) {
                    $result[$lot->id] = $rows;
                }

                continue;
            }
            $mine = $agreed[$lot->id] ?? [];
            if ($lot->unit_price === null || ! in_array($unit, ['hour', 'place', 'flat'], true)) {
                if ($mine !== []) {
                    $warnings[] = $lot->unit_price === null ? "Lot {$lot->number} sans prix unitaire : non facturé." : "Lot {$lot->number} sans unité de prix : non facturé.";
                }

                continue;
            }
            $rows = [];
            if ($unit === 'flat') {
                $key = "lot:{$lot->id}:flat";
                $entered = array_filter(array_keys($mine), fn (string $id) => ($realised[$id] ?? 0) > 0);
                $done = $settled[$key] ?? 0;
                if ($entered !== [] || $done !== 0) {
                    $rows[] = ['session_id' => null, 'session_label' => 'Lot '.$lot->number, 'match_key' => $key, 'unit' => 'flat',
                        'due_quantity' => ($entered === [] ? 0 : 1) - $done, 'settled' => $done,
                        'trainees' => array_values(array_map(fn (string $id) => ['enrolment_id' => $id, 'minutes' => $realised[$id]], $entered))];
                }
            } else {
                $bySession = [];
                foreach ($mine as $id => $sessionId) {
                    $bySession[$sessionId][] = $id;
                }
                foreach ($bySession as $sessionId => $enrolmentIds) {
                    $source = $unit === 'hour' ? $closed : $realised;
                    $trainees = [];
                    foreach ($enrolmentIds as $id) {
                        if (($source[$id] ?? 0) > 0) {
                            $trainees[] = ['enrolment_id' => $id, 'minutes' => $source[$id]];
                        }
                        if ($unit === 'hour' && ($realised[$id] ?? 0) > ($closed[$id] ?? 0)) {
                            $warnings[] = 'Mois non clôturé : '.$label($sessionId).'.';
                        }
                    }
                    $key = "lot:{$lot->id}:session:{$sessionId}:".($unit === 'hour' ? 'hours' : 'places');
                    $quantity = $unit === 'hour' ? array_sum(array_column($trainees, 'minutes')) : count($trainees);
                    $done = $settled[$key] ?? 0;
                    if ($quantity !== 0 || $done !== 0) {
                        $rows[] = ['session_id' => $sessionId, 'session_label' => $label($sessionId), 'match_key' => $key, 'unit' => $unit,
                            'due_quantity' => $quantity - $done, 'settled' => $done, 'trainees' => $trainees];
                    }
                }
            }
            if ($rows !== []) {
                $result[$lot->id] = $rows;
            }
        }

        return ['lots' => $result, 'warnings' => array_values(array_unique($warnings))];
    }

    /**
     * The rows of a « session » lot: the flat price of each session due
     * (« :session »), the cancellation fee of each session cancelled by the
     * buyer (« :cancellation », its price in unit_price_cents), and any key
     * already settled (due = computed − settled).
     *
     * @param  array<string, array<string, mixed>>  $dues  session id => SessionDues row
     * @param  array<string, int>  $settled
     * @param  list<string>  $warnings
     * @return list<Row>
     */
    private static function sessionRows(CommitmentLot $lot, array $dues, array $settled, array &$warnings): array
    {
        if ($lot->unit_price === null) {
            if (collect($dues)->contains(fn (array $d) => in_array($d['state'], ['due', 'cancellation'], true))) {
                $warnings[] = "Lot {$lot->number} sans prix unitaire : non facturé.";
            }

            return [];
        }
        $indemnity = SessionDues::indemnityCents($lot);
        $rows = [];
        foreach ($dues as $sessionId => $due) {
            foreach (['session', 'cancellation'] as $kind) {
                $key = "lot:{$lot->id}:session:{$sessionId}:{$kind}";
                $computed = ($kind === 'session' && $due['state'] === 'due') || ($kind === 'cancellation' && $due['state'] === 'cancellation') ? 1 : 0;
                $done = $settled[$key] ?? 0;
                if ($computed === 0 && $done === 0) {
                    continue;
                }
                $rows[] = ['session_id' => $sessionId, 'session_label' => $due['label'], 'match_key' => $key, 'unit' => $kind,
                    'due_quantity' => $computed - $done, 'settled' => $done,
                    'unit_price_cents' => $kind === 'cancellation' ? $indemnity : null,
                    'trainees' => $kind === 'cancellation' ? [] : array_map(fn (string $id, int $m) => ['enrolment_id' => $id, 'minutes' => $m],
                        array_keys($due['enrolment_minutes']), array_values($due['enrolment_minutes']))];
            }
        }

        return $rows;
    }
}
