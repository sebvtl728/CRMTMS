<?php

namespace App\Modules\Marches\Billing;

use App\Modules\Crm\Public\Fiches;
use App\Modules\Marches\Commitments\PublicCommitment;
use App\Modules\Sessions\Public\SessionLookup;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * The annex of a commitment invoice billed by the hour (spec M4 § 5.4),
 * printed after the invoice in the same PDF (Finance\Public\InvoiceAnnexes):
 * for each hour line, its trainees (last name, first name) and their hours
 * realised over the invoiced period, closed months only (the hours at the
 * end of the period minus those at the end of the month before). Place and
 * flat lines have no annex. Bounded queries whatever the number of lines.
 */
final class TraineeAnnex
{
    /**
     * @param  array{id: string, commitment_id: string, period_from: ?string, period_to: ?string, lines: list<array{label: string, match_key: ?string, match_quantity: ?int}>}  $piece
     * @return list<array{title: string, columns: list<string>, rows: list<list<string>>}>
     */
    public static function of(array $piece): array
    {
        $keys = array_values(array_filter(array_column($piece['lines'], 'match_key'), fn (?string $k) => $k !== null && str_ends_with($k, ':hours')));
        if ($keys === [] || $piece['period_from'] === null || $piece['period_to'] === null) {
            return [];
        }
        $commitment = PublicCommitment::query()->find($piece['commitment_id']);
        if ($commitment === null) {
            return [];
        }
        $before = date('Y-m', strtotime(substr($piece['period_from'], 0, 7).'-01 -1 month'));
        $end = self::traineeMinutes($commitment, substr($piece['period_to'], 0, 7));
        $start = self::traineeMinutes($commitment, $before);

        $enrolments = [];
        foreach ($keys as $key) {
            $enrolments = [...$enrolments, ...array_keys($end[$key]['minutes'] ?? [])];
        }
        $persons = SessionLookup::enrolmentPersons($enrolments);
        $names = app(Fiches::class)->personLabels(array_values($persons));

        $sections = [];
        foreach ($piece['lines'] as $line) {
            $key = $line['match_key'];
            if ($key === null || ! isset($end[$key])) {
                continue;
            }
            $rows = [];
            foreach ($end[$key]['minutes'] as $enrolmentId => $minutes) {
                $period = $minutes - ($start[$key]['minutes'][$enrolmentId] ?? 0);
                if ($period === 0) {
                    continue;
                }
                $name = $names[$persons[$enrolmentId] ?? ''] ?? null;
                $rows[] = [
                    $name === null ? '-' : trim(mb_strtoupper((string) $name['last_name']).' '.$name['first_name']),
                    str_replace('.', ',', (string) BigDecimal::of($period)->dividedBy(60, 2, RoundingMode::HalfUp)),
                ];
            }
            if ($rows === []) {
                continue;
            }
            usort($rows, fn (array $a, array $b) => strcmp($a[0], $b[0]));
            $sections[] = ['title' => $line['label'], 'columns' => ['Stagiaire', 'Heures sur la période'], 'rows' => $rows];
        }

        return $sections;
    }

    /** @return array<string, array{minutes: array<string, int>}> match key => trainee minutes (closed months, until the end of $month) */
    private static function traineeMinutes(PublicCommitment $commitment, string $month): array
    {
        $found = [];
        foreach (BillableQuantities::forCommitment($commitment, $month)['lots'] as $rows) {
            foreach ($rows as $row) {
                if ($row['unit'] === 'hour') {
                    $found[$row['match_key']] = ['minutes' => array_column($row['trainees'], 'minutes', 'enrolment_id')];
                }
            }
        }

        return $found;
    }
}
