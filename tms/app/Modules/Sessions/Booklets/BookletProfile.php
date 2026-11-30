<?php

namespace App\Modules\Sessions\Booklets;

use App\Modules\Catalogue\Trainings;
use App\Modules\Sessions\Attendance\Attendances;
use App\Modules\Sessions\Enrolments\Enrolment;
use App\Modules\Sessions\Public\Paperwork;
use App\Modules\Sessions\Sessions\TrainingSession;
use Illuminate\Support\Str;

/**
 * Which parts of the follow-up booklet a trainee has in a dossier: « centre »
 * (a live enrolment whose training has the booklet switch), « company » (a
 * known alternance contract), « placement » (step 2). A part never takes away
 * a page already typed: that is the pages' rule, not the profile's.
 */
final class BookletProfile
{
    /**
     * @return array{centre: bool, company: bool, placement: bool}
     */
    public static function of(string $dossierId, string $personId): array
    {
        if (! Str::isUuid($dossierId) || ! Str::isUuid($personId)) {
            return ['centre' => false, 'company' => false, 'placement' => false];
        }

        return [
            'centre' => self::centreEnrolments($dossierId, $personId) !== [],
            'company' => Paperwork::alternance($dossierId) !== null,
            'placement' => false,
        ];
    }

    /**
     * The live enrolments of the person in the dossier whose training has
     * the booklet switch.
     *
     * @return list<Enrolment>
     */
    public static function centreEnrolments(string $dossierId, string $personId): array
    {
        $enrolments = Enrolment::query()->where('dossier_id', $dossierId)->where('person_id', $personId)
            ->whereIn('status', Attendances::ATTENDING)->orderBy('created_at')->get();
        if ($enrolments->isEmpty()) {
            return [];
        }
        $trainingBySession = TrainingSession::withTrashed()->whereIn('id', $enrolments->pluck('training_session_id')->unique()->all())->pluck('training_id', 'id');
        $trainings = app(Trainings::class)->findMany($trainingBySession->filter()->unique()->values()->all());

        return $enrolments->filter(function (Enrolment $e) use ($trainingBySession, $trainings): bool {
            $trainingId = $trainingBySession[$e->training_session_id] ?? null;

            return $trainingId !== null && ($trainings[$trainingId]->followUpBooklet ?? false);
        })->values()->all();
    }
}
