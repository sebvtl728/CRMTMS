<?php

namespace App\Modules\Marches\Orientation;

use App\Modules\Core\Users\User;
use App\Modules\Crm\Public\Fiches;
use App\Modules\Marches\Commitments\CommitmentLot;
use App\Modules\Marches\Places\FundedEnrolments;
use App\Modules\Sessions\Public\Exits;
use App\Modules\Sessions\Public\SessionLookup;
use Carbon\CarbonImmutable;

/**
 * The six-month follow-ups to record (Marchés M5): the trainees funded by a
 * lot of a commitment $user is responsible for, who entered, left six months
 * ago at least (and eighteen at most: later, no reminder) and whose situation
 * six months later is not recorded. A fixed number of queries.
 */
final class Followups
{
    /** @return list<array{enrolment_id: string, person_label: string, commitment_id: string, commitment_label: string, lot_label: string, exit_on: string, url: string}> */
    public static function pending(User $user): array
    {
        $lots = CommitmentLot::query()->join('public_commitments', 'public_commitments.id', '=', 'commitment_lots.commitment_id')
            ->where('public_commitments.responsible_user_id', $user->getKey())->whereNull('public_commitments.deleted_at')
            ->get(['commitment_lots.id', 'commitment_lots.number', 'commitment_lots.title', 'commitment_lots.commitment_id', 'public_commitments.title as commitment_title'])
            ->keyBy('id');
        if ($lots->isEmpty()) {
            return [];
        }
        $candidates = [];
        foreach (FundedEnrolments::forLots($lots->keys()->all()) as $lotId => $enrolments) {
            foreach ($enrolments as $enrolmentId => $e) {
                if (in_array($e['status'], FundedEnrolments::ENTERED, true)) {
                    $candidates[$enrolmentId] ??= ['lot' => $lots->get($lotId), 'dossier_id' => $e['dossier_id']];
                }
            }
        }
        $today = CarbonImmutable::now('Europe/Paris')->toDateString();
        $due = [];
        foreach (Exits::forEnrolments(array_keys($candidates)) as $enrolmentId => $exit) {
            if ($exit['exit_on'] === null || $exit['followup_situation'] !== null) {
                continue;
            }
            $exitOn = CarbonImmutable::parse($exit['exit_on']);
            if ($exitOn->addMonthsNoOverflow(6)->toDateString() <= $today && $today < $exitOn->addMonthsNoOverflow(18)->toDateString()) {
                $due[$enrolmentId] = $exit['exit_on'];
            }
        }
        if ($due === []) {
            return [];
        }
        $persons = SessionLookup::enrolmentPersons(array_keys($due));
        $names = app(Fiches::class)->personLabels(array_values($persons));

        $rows = [];
        foreach ($due as $enrolmentId => $exitOn) {
            $lot = $candidates[$enrolmentId]['lot'];
            $rows[] = [
                'enrolment_id' => (string) $enrolmentId,
                'person_label' => $names[$persons[$enrolmentId] ?? '']['label'] ?? 'Stagiaire',
                'commitment_id' => (string) $lot->getAttribute('commitment_id'),
                'commitment_label' => (string) $lot->getAttribute('commitment_title'),
                'lot_label' => 'Lot '.$lot->getAttribute('number').' : '.$lot->getAttribute('title'),
                'exit_on' => $exitOn,
                'url' => '/dossiers/'.$candidates[$enrolmentId]['dossier_id'],
            ];
        }
        usort($rows, fn (array $a, array $b) => [$a['exit_on'], $a['person_label']] <=> [$b['exit_on'], $b['person_label']]);

        return $rows;
    }
}
