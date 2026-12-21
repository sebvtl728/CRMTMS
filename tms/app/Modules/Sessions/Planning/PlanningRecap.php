<?php

namespace App\Modules\Sessions\Planning;

use App\Modules\Sessions\Modules\DatingMode;
use App\Modules\Sessions\Modules\SessionModules;
use App\Modules\Sessions\Resources\ClosurePeriods;
use App\Modules\Sessions\Sessions\TrainingSession;

/**
 * The recap over the calendar of a session (« Planning » tab, week and month):
 * how much is planned against what is due, the first and last days, and the
 * points that look like a wrong date. It tells, it never blocks nor corrects.
 *
 * Built from the rows the page already has: overlaps and placements are the
 * alerts of the séances (Conflicts), holidays and closures those of
 * PublicHolidays and WorkingDays. Cancelled séances count for nothing.
 *
 * @phpstan-type Item array{text: string, date: string|null, end: string|null}
 * @phpstan-type Point array{type: string, title: string, items: list<Item>}
 */
final class PlanningRecap
{
    /** A day planned beyond this many minutes is pointed at. */
    public const LONG_DAY_MINUTES = 480;

    private const WEEKDAYS = [1 => 'lun.', 'mar.', 'mer.', 'jeu.', 'ven.', 'sam.', 'dim.'];

    /**
     * @param  list<array<string, mixed>>  $seances  SeanceRows::forSession(), every séance of the session
     * @param  list<array<string, mixed>>  $modules  SessionModules::rows()
     * @param  list<array<string, mixed>>  $placements  PlacementPeriods::rows()
     * @param  array<string, list<string>>  $intervalDays  working days of the interval modules, by module
     * @return array{seances: int, scheduled: string, planned: string, first: string, last: string, points: list<Point>}|null null without a planned séance
     */
    public static function of(TrainingSession $session, array $seances, array $modules, array $placements, array $intervalDays): ?array
    {
        $byDay = [];
        foreach ($seances as $seance) {
            if ($seance['status'] === Seance::PLANNED) {
                $byDay[(string) $seance['date']][] = $seance;
            }
        }
        if ($byDay === []) {
            return null;
        }
        ksort($byDay);
        $days = array_keys($byDay);
        $first = $days[0];
        $last = $days[count($days) - 1];
        $start = $session->starts_on->toDateString();
        $end = $session->ends_on->toDateString();
        $closures = ClosurePeriods::between(WorkingDays::day($first), WorkingDays::day($last));
        $closed = WorkingDays::closedDays($closures, $first, $last);

        $found = array_fill_keys(['outside', 'weekend', 'holiday', 'closure', 'placement', 'seance_overlap', 'long_day'], []);
        foreach ($byDay as $day => $rows) {
            $alerts = array_column(array_merge(...array_column($rows, 'alerts')), 'type');
            if ($day < $start || $day > $end) {
                $found['outside'][] = self::day($day);
            }
            if (WorkingDays::day($day)->isoWeekday() > 5) {
                $found['weekend'][] = self::day($day);
            }
            if (($holiday = PublicHolidays::label($day)) !== null) {
                $found['holiday'][] = self::day($day, $holiday);
            }
            if (isset($closed[$day])) {
                $found['closure'][] = self::day($day, $closed[$day]);
            }
            // The own dates of one trainee are no mistake: the group keeps its séance.
            if (in_array('placement', $alerts, true) && self::within($day, $placements)) {
                $found['placement'][] = self::day($day);
            }
            $minutes = array_sum(array_column($rows, 'minutes'));
            if (in_array('seance_overlap', $alerts, true)) {
                $found['seance_overlap'][] = self::day($day);
            } elseif ($minutes > self::LONG_DAY_MINUTES) {
                $found['long_day'][] = self::day($day, SessionModules::label($minutes));
            }
        }

        // The days a séance could be missing on: not in a common placement, nor
        // in an interval module dated on a part of the session.
        $busy = [];
        foreach ($modules as $module) {
            if (($module['starts_on'] ?? $start) > $start || ($module['ends_on'] ?? $end) < $end) {
                $busy += array_flip($intervalDays[$module['id']] ?? []);
            }
        }
        $free = array_values(array_filter(WorkingDays::between($first, $last, $closures),
            fn (string $day) => ! isset($busy[$day]) && ! self::within($day, $placements)));
        $found['empty_day'] = self::emptyDays($free, $byDay);
        $found['empty_week'] = self::emptyWeeks($free, $byDay);

        $dated = array_values(array_filter($modules, fn (array $m) => $m['dating_mode'] === DatingMode::Seances->value));
        $found['hours'] = self::hours($dated, $byDay);

        $titles = [
            'outside' => 'Hors des dates de la session',
            'weekend' => 'Week-end',
            'holiday' => 'Jour férié',
            'closure' => 'Pendant une fermeture',
            'placement' => 'Pendant un stage',
            'seance_overlap' => 'Séances qui se chevauchent',
            'long_day' => 'Journée de plus de '.SessionModules::label(self::LONG_DAY_MINUTES),
            'empty_day' => 'Jour habituel sans séance',
            'empty_week' => 'Semaines sans séance',
            'hours' => 'Heures des modules',
        ];
        $points = [];
        foreach ($titles as $type => $title) {
            if ($found[$type] !== []) {
                $points[] = ['type' => $type, 'title' => $title, 'items' => $found[$type]];
            }
        }

        return [
            'seances' => array_sum(array_map('count', $byDay)),
            'scheduled' => SessionModules::label((int) array_sum(array_column($dated, 'scheduled_minutes'))),
            'planned' => SessionModules::label((int) array_sum(array_column($dated, 'planned_minutes'))),
            'first' => $first,
            'last' => $last,
            'points' => $points,
        ];
    }

    /**
     * Days left empty in a week that has séances, when the session usually
     * works that weekday (at least one time out of two). A weekday met only
     * once tells no habit: it counts between two planned days.
     *
     * @param  list<string>  $free
     * @param  array<string, mixed>  $byDay
     * @return list<Item>
     */
    private static function emptyDays(array $free, array $byDay): array
    {
        $planned = [];
        foreach ($byDay as $day => $_) {
            $planned[self::monday($day)] = true;
        }
        $days = array_values(array_filter($free, fn (string $day) => isset($planned[self::monday($day)])));
        $met = array_fill(1, 5, 0);
        $used = array_fill(1, 5, 0);
        foreach ($days as $day) {
            $weekday = WorkingDays::day($day)->isoWeekday();
            $met[$weekday]++;
            $used[$weekday] += isset($byDay[$day]) ? 1 : 0;
        }
        $items = [];
        foreach ($days as $i => $day) {
            $weekday = WorkingDays::day($day)->isoWeekday();
            $usual = $met[$weekday] === 1
                ? isset($days[$i - 1], $days[$i + 1], $byDay[$days[$i - 1]], $byDay[$days[$i + 1]])
                : $used[$weekday] > 0 && 2 * $used[$weekday] >= $met[$weekday];
            if (! isset($byDay[$day]) && $usual) {
                $items[] = self::day($day);
            }
        }

        return $items;
    }

    /**
     * Stretches of whole weeks without a séance. When they come back all
     * along the session (alternance: at least three stretches, a quarter of
     * the weeks), only those longer than usual (the median) are pointed at.
     *
     * @param  list<string>  $free
     * @param  array<string, mixed>  $byDay
     * @return list<Item>
     */
    private static function emptyWeeks(array $free, array $byDay): array
    {
        $weeks = [];
        foreach ([...$free, ...array_keys($byDay)] as $day) {
            $weeks[self::monday($day)][] = $day;
        }
        ksort($weeks);
        $stretches = [];
        $open = false;
        foreach ($weeks as $days) {
            $empty = array_filter($days, fn (string $day) => isset($byDay[$day])) === [];
            if ($empty) {
                if (! $open) {
                    $stretches[] = ['from' => $days[0], 'to' => $days[0], 'weeks' => 0];
                }
                $at = count($stretches) - 1;
                $stretches[$at]['to'] = $days[count($days) - 1];
                $stretches[$at]['weeks']++;
            }
            $open = $empty;
        }
        $lengths = array_column($stretches, 'weeks');
        sort($lengths);
        if (count($lengths) >= 3 && 4 * array_sum($lengths) >= count($weeks)) {
            $usual = $lengths[intdiv(count($lengths) - 1, 2)];
            $stretches = array_filter($stretches, fn (array $s) => $s['weeks'] > $usual);
        }

        return array_values(array_map(fn (array $s) => [
            'text' => 'du '.Conflicts::french($s['from']).' au '.Conflicts::french($s['to']),
            'date' => $s['from'],
            'end' => $s['to'],
        ], $stretches));
    }

    /**
     * Modules in séances planned under or over their hours, on their last séance.
     *
     * @param  list<array<string, mixed>>  $modules
     * @param  array<string, list<array<string, mixed>>>  $byDay
     * @return list<Item>
     */
    private static function hours(array $modules, array $byDay): array
    {
        $lastDay = [];
        foreach ($byDay as $day => $rows) {
            foreach ($rows as $row) {
                $lastDay[$row['module_id']] = $day;
            }
        }
        $items = [];
        foreach ($modules as $module) {
            if ($module['planned_minutes'] !== null && $module['scheduled_minutes'] !== $module['planned_minutes']) {
                $day = $lastDay[$module['id']] ?? null;
                $items[] = ['text' => "{$module['title']} : {$module['scheduled']} planifiées pour {$module['planned']} prévues", 'date' => $day, 'end' => $day];
            }
        }

        return $items;
    }

    /**
     * @param  list<array<string, mixed>>  $placements
     */
    private static function within(string $day, array $placements): bool
    {
        foreach ($placements as $placement) {
            if ($placement['starts_on'] <= $day && $placement['ends_on'] >= $day) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return Item
     */
    private static function day(string $day, ?string $detail = null): array
    {
        $text = self::WEEKDAYS[WorkingDays::day($day)->isoWeekday()].' '.Conflicts::french($day);

        return ['text' => $detail === null ? $text : "{$text} ({$detail})", 'date' => $day, 'end' => $day];
    }

    private static function monday(string $day): string
    {
        return WorkingDays::day($day)->startOfWeek()->toDateString();
    }
}
