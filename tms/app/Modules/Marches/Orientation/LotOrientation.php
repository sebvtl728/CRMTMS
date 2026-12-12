<?php

namespace App\Modules\Marches\Orientation;

use App\Modules\Marches\Places\FundedEnrolments;
use App\Modules\Sessions\Public\Exits;
use App\Modules\Sessions\Public\Prescriptions;
use Carbon\CarbonImmutable;

/**
 * The oriented trainees of a lot (Marchés M5): per prescriber, the funded
 * trainees of the lot (waitlisted apart), those who entered (states holding a
 * place) and those who left; and the exits of the lot per situation family,
 * at the exit and six months later. A fixed number of queries whatever the
 * number of lots.
 */
final class LotOrientation
{
    public const WITHOUT = 'Sans prescription';

    /**
     * @param  list<string>  $lotIds
     * @return array<string, array{prescribers: list<array{id: ?string, label: string, oriented: int, entered: int, exited: int}>, exits: array{at_exit: array<string, int>, at_six_months: array<string, int>}}>
     */
    public static function forLots(array $lotIds): array
    {
        if ($lotIds === []) {
            return [];
        }
        $funded = FundedEnrolments::forLots($lotIds);
        $enrolmentIds = array_values(array_unique(array_merge(...array_values(array_map('array_keys', $funded)) ?: [[]])));
        $prescriptions = Prescriptions::forEnrolments($enrolmentIds);
        $exits = Exits::forEnrolments($enrolmentIds);
        $today = CarbonImmutable::now('Europe/Paris')->toDateString();
        $empty = array_fill_keys([...Exits::FAMILIES, 'none'], 0);

        $out = [];
        foreach ($lotIds as $lotId) {
            $rows = [];
            $atExit = $empty;
            $atSix = $empty;
            foreach ($funded[$lotId] ?? [] as $enrolmentId => $e) {
                if ($e['status'] === 'waitlisted') {
                    continue;
                }
                $p = $prescriptions[$enrolmentId] ?? null;
                $key = $p['prescriber_id'] ?? '';
                $rows[$key] ??= ['id' => $p['prescriber_id'] ?? null, 'label' => $p['prescriber_label'] ?? self::WITHOUT, 'oriented' => 0, 'entered' => 0, 'exited' => 0];
                $rows[$key]['oriented']++;
                if (! in_array($e['status'], FundedEnrolments::ENTERED, true)) {
                    continue;
                }
                $rows[$key]['entered']++;
                $exit = $exits[$enrolmentId] ?? null;
                if ($exit === null || $exit['exit_on'] === null || $exit['exit_on'] > $today) {
                    continue;
                }
                $rows[$key]['exited']++;
                $atExit[self::family($exit['exit_situation'])]++;
                if (CarbonImmutable::parse($exit['exit_on'])->addMonthsNoOverflow(6)->toDateString() <= $today) {
                    $atSix[self::family($exit['followup_situation'])]++;
                }
            }
            uasort($rows, fn (array $a, array $b) => [$a['id'] === null, mb_strtolower($a['label'])] <=> [$b['id'] === null, mb_strtolower($b['label'])]);
            $out[$lotId] = ['prescribers' => array_values($rows), 'exits' => ['at_exit' => $atExit, 'at_six_months' => $atSix]];
        }

        return $out;
    }

    /** @param  array{family: string}|null  $situation */
    private static function family(?array $situation): string
    {
        if ($situation === null) {
            return 'none';
        }

        return in_array($situation['family'], Exits::FAMILIES, true) ? $situation['family'] : 'other';
    }
}
