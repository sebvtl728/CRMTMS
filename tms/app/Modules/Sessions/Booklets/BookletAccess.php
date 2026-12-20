<?php

namespace App\Modules\Sessions\Booklets;

use App\Modules\Catalogue\Trainings;
use App\Modules\Core\Access\AccessScope;
use App\Modules\Core\Access\Scopes;
use App\Modules\Core\Users\User;
use App\Modules\Crm\Public\UserDas;
use App\Modules\Sessions\Attendance\Attendances;
use App\Modules\Sessions\Booklets\Opening\FollowUpBooklet;
use App\Modules\Sessions\Dossiers\Dossier;
use App\Modules\Sessions\Enrolments\Enrolment;
use App\Modules\Sessions\Permissions;
use App\Modules\Sessions\Planning\PlacementPeriod;
use App\Modules\Sessions\Planning\Seance;
use App\Modules\Sessions\Public\Paperwork;
use App\Modules\Sessions\Sessions\TrainingSession;
use App\Modules\Sessions\Trainers\Trainers;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * Who follows which booklet: a booklet is the parcours of a person in a
 * dossier (spec 2026-11-30, § 11 bis 1), reached by sessions.booklets.manage
 * on its scope - « Ses fiches » (responsible or creator of the dossier),
 * « Ses DAS » (DAS of the session), « Ses séances » (a session where the
 * trainer linked to the user has a séance not cancelled), « Tout ». Only live enrolments
 * (enrolled, confirmed, left) of a dossier out of the trash, whose profile
 * has a part: the training of the session has the booklet switch (centre),
 * the dossier an alternance contract (company) or the session a placement
 * period (placement); and, whatever the profile became (switch off,
 * enrolment cancelled), any enrolment of a parcours with a saved page,
 * mark or company visit, read only.
 */
final class BookletAccess
{
    /**
     * One row (dossier_id, person_id) per parcours the user reaches. A
     * grouped query: read it with get() or paginate(), never count() (the
     * aggregate ignores the grouping and counts the first group).
     *
     * @return Builder<Enrolment>
     */
    public static function parcours(User $user): Builder
    {
        $query = Enrolment::query()
            ->whereIn('enrolments.dossier_id', Dossier::query()->select('id'))
            ->where(fn (Builder $q) => $q
                ->where(fn (Builder $live) => $live
                    ->whereIn('enrolments.status', Attendances::ATTENDING)
                    ->where(fn (Builder $part) => $part
                        ->whereIn('enrolments.training_session_id', TrainingSession::withTrashed()
                            ->whereIn('training_id', app(Trainings::class)->withFollowUpBooklet())->select('id'))
                        ->orWhereIn('enrolments.dossier_id', Paperwork::alternanceDossierIds())
                        // A session (out of the trash) with a placement period: the placement part.
                        ->orWhereIn('enrolments.training_session_id', PlacementPeriod::query()
                            ->whereIn('training_session_id', TrainingSession::query()->select('id'))->select('training_session_id'))))
                // A page or a mark saved stays reachable whatever the profile became (§ 11 bis 2 and 3).
                ->orWhereExists(FollowUpPage::query()->select('id')
                    ->whereColumn('follow_up_pages.dossier_id', 'enrolments.dossier_id')
                    ->whereColumn('follow_up_pages.person_id', 'enrolments.person_id'))
                ->orWhereExists(FollowUpEvaluation::query()->select('id')
                    ->whereColumn('follow_up_evaluations.dossier_id', 'enrolments.dossier_id')
                    ->whereColumn('follow_up_evaluations.person_id', 'enrolments.person_id'))
                // The signed opening (its archives are proofs).
                ->orWhereExists(FollowUpBooklet::query()->select('id')
                    ->whereColumn('follow_up_booklets.dossier_id', 'enrolments.dossier_id')
                    ->whereColumn('follow_up_booklets.person_id', 'enrolments.person_id'))
                // A company visit too (out of the trash).
                ->orWhereExists(FollowUpVisit::query()->select('id')
                    ->whereColumn('follow_up_visits.dossier_id', 'enrolments.dossier_id')
                    ->whereColumn('follow_up_visits.person_id', 'enrolments.person_id')));

        $query = match (Scopes::of($user, Permissions::BOOKLETS_MANAGE)) {
            null => $query->whereRaw('false'),
            AccessScope::All => $query,
            AccessScope::Own => $query->whereIn('enrolments.dossier_id', Dossier::query()->select('id')->where(fn (Builder $q) => $q
                ->where('responsible_user_id', $user->getKey())->orWhere('created_by', $user->getKey()))),
            AccessScope::Das => $query->whereIn('enrolments.training_session_id', TrainingSession::withTrashed()
                ->whereIn('das_id', UserDas::ids($user))->select('id')),
            AccessScope::Trainer => ($trainer = Trainers::forUser($user)) === null
                ? $query->whereRaw('false')
                // As the apprenticeship booklet (Admission::trainerDossierIds): a cancelled séance does not count.
                : $query->whereIn('enrolments.training_session_id', Seance::query()
                    ->where('trainer_id', $trainer->id)->where('status', '<>', Seance::CANCELLED)->select('training_session_id')),
        };

        return $query->select('enrolments.dossier_id', 'enrolments.person_id')->groupBy('enrolments.dossier_id', 'enrolments.person_id');
    }

    public static function allows(User $user, string $dossierId, string $personId): bool
    {
        if (! Str::isUuid($dossierId) || ! Str::isUuid($personId)) {
            return false;
        }

        return self::parcours($user)->where('enrolments.dossier_id', $dossierId)->where('enrolments.person_id', $personId)->exists();
    }
}
