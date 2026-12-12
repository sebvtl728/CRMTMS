<?php

namespace App\Modules\Marches\Reports;

use App\Modules\Crm\Public\Fiches;
use App\Modules\Marches\Commitments\PublicCommitment;
use App\Modules\Marches\Orientation\LotOrientation;
use App\Modules\Marches\Places\FundedEnrolments;
use App\Modules\Sessions\Public\Exits;
use App\Modules\Sessions\Public\Prescriptions;
use App\Modules\Sessions\Public\RealisedHours;
use App\Modules\Sessions\Public\SessionLookup;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * The nominative list of a commitment (Marchés M6a): one row per trainee of
 * its lots (FundedEnrolments, waiting list included, state in words), with
 * the same rules as the report: an exit date only once passed, an abandon
 * with its date and reason, « Sans prescription » for a trainee not
 * oriented. Sorted by lot, session start, name; a fixed number of queries.
 */
final class TraineeRows
{
    private const STATUS = [
        'enrolled' => 'Inscrit', 'waitlisted' => 'En attente', 'confirmed' => 'Confirmé', 'abandoned' => 'Abandon', 'cancelled' => 'Annulé',
    ];

    /** A name compared without case nor accents (« de Brito » before « Zola »). */
    private static function key(string $name): string
    {
        return mb_strtolower(Str::ascii($name));
    }

    /** @return list<array<string, mixed>> */
    public static function for(PublicCommitment $c): array
    {
        $lots = $c->lots()->orderBy('position')->orderBy('number')->get(['id', 'number', 'title', 'position']);
        $funded = FundedEnrolments::forLots($lots->pluck('id')->all());
        $enrolmentIds = array_values(array_unique(array_merge([], ...array_values(array_map('array_keys', $funded)))));
        if ($enrolmentIds === []) {
            return [];
        }
        $sessions = SessionLookup::many(array_values(array_unique(array_merge([], ...array_map(fn (array $l) => array_column($l, 'session_id'), array_values($funded))))));
        $persons = SessionLookup::enrolmentPersons($enrolmentIds);
        $names = app(Fiches::class)->personLabels(array_values(array_unique($persons)));
        $prescriptions = Prescriptions::forEnrolments($enrolmentIds);
        $exits = Exits::forEnrolments($enrolmentIds);
        $hours = RealisedHours::forEnrolments($enrolmentIds);
        $today = CarbonImmutable::now('Europe/Paris')->toDateString();

        $rows = [];
        foreach ($lots as $position => $lot) {
            foreach ($funded[$lot->id] ?? [] as $enrolmentId => $e) {
                $session = $sessions[$e['session_id']] ?? null;
                $name = $names[$persons[$enrolmentId] ?? ''] ?? null;
                $p = $prescriptions[$enrolmentId] ?? null;
                $x = $exits[$enrolmentId] ?? null;
                // Only an entered trainee leaves (as LotOrientation counts them); an abandon on its own date.
                $exitOn = ! in_array($e['status'], FundedEnrolments::ENTERED, true) ? null
                    : ($e['status'] === 'abandoned' ? ($x['left_on'] ?? $x['exit_on'] ?? null) : ($x['exit_on'] ?? null));
                $rows[] = [
                    'sort' => [$position, $session['starts_on'] ?? '', $session['number'] ?? '', self::key($name['last_name'] ?? ''), self::key($name['first_name'] ?? '')],
                    'lot' => $lot->number,
                    'lot_title' => $lot->title,
                    'session_number' => $session['number'] ?? null,
                    'session_label' => $session['label'] ?? null,
                    'session_starts_on' => $session['starts_on'] ?? null,
                    'session_ends_on' => $session['ends_on'] ?? null,
                    'last_name' => $name['last_name'] ?? null,
                    'first_name' => $name['first_name'] ?? null,
                    'prescriber' => $p['prescriber_label'] ?? LotOrientation::WITHOUT,
                    'prescription_number' => $p['number'] ?? null,
                    'prescribed_on' => $p['prescribed_on'] ?? null,
                    'status' => self::STATUS[$e['status']] ?? $e['status'],
                    'agreed' => $e['agreed'],
                    'entered_on' => $x['entered_on'] ?? null,
                    'exit_on' => $exitOn !== null && $exitOn <= $today ? $exitOn : null,
                    'abandon_reason' => $x['abandon_reason'] ?? null,
                    'planned_minutes' => $hours[$enrolmentId]['enrolment_planned_minutes'] ?? 0,
                    'realised_minutes' => $hours[$enrolmentId]['realised_minutes'] ?? 0,
                    'exit_situation' => $x['exit_situation']['label'] ?? null,
                    'followup_situation' => $x['followup_situation']['label'] ?? null,
                    'followup_on' => $x['followup_on'] ?? null,
                ];
            }
        }
        usort($rows, fn (array $a, array $b) => $a['sort'] <=> $b['sort']);

        return array_map(function (array $r): array {
            unset($r['sort']);

            return $r;
        }, $rows);
    }
}
