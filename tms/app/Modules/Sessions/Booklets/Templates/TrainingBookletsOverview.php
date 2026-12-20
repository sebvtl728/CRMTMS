<?php

namespace App\Modules\Sessions\Booklets\Templates;

use App\Modules\Catalogue\TrainingData;
use App\Modules\Catalogue\Trainings;
use App\Modules\Sessions\Attendance\Attendances;
use App\Modules\Sessions\Enrolments\Enrolment;

/**
 * « Par formation » of the booklets screen: every active training, by DAS,
 * with the booklet of each kind, why, and how many trainees it follows.
 * A fixed number of queries whatever the number of trainings.
 */
final class TrainingBookletsOverview
{
    /** @return list<array{das: string, trainings: list<array<string, mixed>>}> */
    public static function byDas(): array
    {
        $trainings = app(Trainings::class)->options();
        $ids = array_map(fn (TrainingData $t) => $t->id, $trainings);
        $templates = app(BookletTemplates::class);
        $alternance = $templates->resolve($ids, BookletKind::Alternance);
        $centre = $templates->resolve($ids, BookletKind::Centre);
        $trainees = $ids === [] ? collect() : Enrolment::query()
            ->join('training_sessions', 'training_sessions.id', '=', 'enrolments.training_session_id')
            ->whereNull('training_sessions.deleted_at')
            ->whereIn('training_sessions.training_id', $ids)->whereIn('enrolments.status', Attendances::ATTENDING)
            ->groupBy('training_sessions.training_id')
            ->selectRaw('training_sessions.training_id as training_id, count(distinct enrolments.person_id) as n')
            ->pluck('n', 'training_id');

        $groups = [];
        foreach ($trainings as $t) {
            $groups[$t->das_label ?? ''][] = [
                'id' => $t->id,
                'title' => $t->title,
                'href' => '/catalogue/'.$t->id,
                'alternance' => ['name' => $alternance[$t->id]['template']->name, 'why' => self::why($alternance[$t->id]['why'], $t)],
                'centre' => ['name' => $centre[$t->id]['template']->name, 'why' => self::why($centre[$t->id]['why'], $t), 'enabled' => $t->followUpBooklet],
                'trainees' => (int) ($trainees[$t->id] ?? 0),
                'list_href' => '/livrets?formation='.$t->id,
            ];
        }
        ksort($groups, SORT_NATURAL | SORT_FLAG_CASE);

        return array_map(fn (string $das, array $rows) => ['das' => $das === '' ? 'Sans DAS' : $das, 'trainings' => $rows], array_keys($groups), array_values($groups));
    }

    /** The reason, in words, shared with the « Livret » block of the training. */
    public static function why(string $why, TrainingData $training): string
    {
        return match ($why) {
            'training' => 'Choisi pour cette formation',
            'das' => 'Choisi pour le DAS '.($training->das_label ?? ''),
            default => 'Livret par défaut',
        };
    }
}
