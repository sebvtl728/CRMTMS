<?php

/*
 * Helpers of the séance journal tests (the booklet filled from the séance),
 * included after Support/lot2a.php and Support/planning.php.
 */

use App\Modules\Catalogue\Training;
use App\Modules\Core\Users\User;
use App\Modules\Crm\People\Person;
use App\Modules\Sessions\Attendance\Attendances;
use App\Modules\Sessions\Booklets\FollowUpGrid;
use App\Modules\Sessions\Enrolments\Enrolment;
use App\Modules\Sessions\Permissions;
use App\Modules\Sessions\Planning\Seance;
use App\Modules\Sessions\Sessions\TrainingSession;

const SJ_GRID = [['title' => 'Cuisine', 'competences' => [
    ['title' => 'Entrées froides', 'skills' => ['Tailler', 'Dresser']],
    ['title' => 'Cuissons', 'skills' => ['Pocher']],
]]];

/**
 * A session of October 2026 whose training has the booklet and a grid, its
 * séances and one trainee (own dossier) per name.
 *
 * @param  list<string>  $names
 * @param  list<string>  $dates  one séance of 3 h each
 * @return array{session: TrainingSession, training: Training, seances: list<Seance>, enrolments: list<Enrolment>}
 */
function sjGroup(array $names = ['Durand'], array $dates = ['2026-10-05']): array
{
    $training = l2Training();
    $training->forceFill(['follow_up_booklet' => true, 'competences' => SJ_GRID])->save();
    $session = l2Session($training, ['starts_on' => '2026-10-01', 'ends_on' => '2026-11-30']);
    $module = plModule($session);

    return [
        'session' => $session,
        'training' => $training,
        'seances' => array_map(fn (string $d) => plSeance($module, $d, '09:00', '12:00'), $dates),
        'enrolments' => array_map(fn (string $n) => l2Enrol(l2Dossier(null, $training), $session,
            Person::query()->create(['first_name' => 'Léa', 'last_name' => $n])), $names),
    ];
}

function sjKey(string $competence = 'Entrées froides'): string
{
    return FollowUpGrid::competenceKey('Cuisine', $competence);
}

function sjAttend(Seance $seance, Enrolment $enrolment, string $status = 'present', ?int $minutes = null, ?string $reason = null): void
{
    app(Attendances::class)->record($seance, $enrolment->id, $status, $minutes, $reason);
}

/** @return array{dossier_id: string, person_id: string} */
function sjPair(Enrolment $enrolment): array
{
    return ['dossier_id' => $enrolment->dossier_id, 'person_id' => $enrolment->person_id];
}

/** Who fills the booklets of every séance. */
function sjUser(): User
{
    return userWithPermissions([Permissions::SESSIONS_VIEW, Permissions::SEANCES_VIEW, Permissions::SEANCES_MANAGE, Permissions::ATTENDANCE_MANAGE, Permissions::BOOKLETS_MANAGE]);
}
