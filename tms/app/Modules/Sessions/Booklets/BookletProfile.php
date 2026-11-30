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
 * (a live enrolment whose training has the booklet switch), « company » (the
 * apprentice of a known alternance contract of the dossier), « placement » (step 2). A part never takes away
 * a page already typed: that is the pages' rule, not the profile's.
 */
final class BookletProfile
{
    /**
     * @return array{centre: bool, company: bool, placement: bool}
     */
    public static function of(string $dossierId, string $personId): array
    {
        return self::forMany([['dossier_id' => $dossierId, 'person_id' => $personId]])[self::key($dossierId, $personId)];
    }

    public static function key(string $dossierId, string $personId): string
    {
        return $dossierId.'|'.$personId;
    }

    /**
     * The profiles of many parcours in a fixed number of queries; each equals of().
     *
     * @param  list<array{dossier_id: string, person_id: string}>  $pairs
     * @return array<string, array{centre: bool, company: bool, placement: bool}>
     */
    public static function forMany(array $pairs): array
    {
        $valid = array_values(array_filter($pairs, fn (array $p) => Str::isUuid($p['dossier_id']) && Str::isUuid($p['person_id'])));
        $centre = self::centreEnrolmentsMany($valid);
        // Only the apprentice of the contract has the company part, not another trainee of the dossier.
        $apprentices = Paperwork::alternanceApprentices(array_values(array_unique(array_column($valid, 'dossier_id'))));

        $out = [];
        foreach ($pairs as $p) {
            $key = self::key($p['dossier_id'], $p['person_id']);
            $out[$key] = [
                'centre' => ($centre[$key] ?? []) !== [],
                'company' => ($apprentices[$p['dossier_id']] ?? null) === $p['person_id'],
                'placement' => false,
            ];
        }

        return $out;
    }

    /**
     * The live enrolments of the person in the dossier whose training has
     * the booklet switch.
     *
     * @return list<Enrolment>
     */
    public static function centreEnrolments(string $dossierId, string $personId): array
    {
        return self::centreEnrolmentsMany([['dossier_id' => $dossierId, 'person_id' => $personId]])[self::key($dossierId, $personId)] ?? [];
    }

    /**
     * @param  list<array{dossier_id: string, person_id: string}>  $pairs
     * @return array<string, list<Enrolment>> by 'dossier|person'
     */
    public static function centreEnrolmentsMany(array $pairs): array
    {
        $pairs = array_values(array_filter($pairs, fn (array $p) => Str::isUuid($p['dossier_id']) && Str::isUuid($p['person_id'])));
        if ($pairs === []) {
            return [];
        }
        $wanted = array_flip(array_map(fn (array $p) => self::key($p['dossier_id'], $p['person_id']), $pairs));
        $enrolments = Enrolment::query()->whereIn('dossier_id', array_unique(array_column($pairs, 'dossier_id')))
            ->whereIn('person_id', array_unique(array_column($pairs, 'person_id')))
            ->whereIn('status', Attendances::ATTENDING)->orderBy('created_at')->get()
            ->filter(fn (Enrolment $e) => isset($wanted[self::key($e->dossier_id, $e->person_id)]));
        if ($enrolments->isEmpty()) {
            return [];
        }
        $trainingBySession = TrainingSession::withTrashed()->whereIn('id', $enrolments->pluck('training_session_id')->unique()->all())->pluck('training_id', 'id');
        $trainings = app(Trainings::class)->findMany($trainingBySession->filter()->unique()->values()->all());

        $out = [];
        foreach ($enrolments as $e) {
            $trainingId = $trainingBySession[$e->training_session_id] ?? null;
            if ($trainingId !== null && ($trainings[$trainingId]->followUpBooklet ?? false)) {
                $out[self::key($e->dossier_id, $e->person_id)][] = $e;
            }
        }

        return $out;
    }
}
