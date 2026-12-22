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
use App\Modules\Sessions\Dossiers\DossierStatus;
use App\Modules\Sessions\Enrolments\Enrolment;
use App\Modules\Sessions\Permissions;
use App\Modules\Sessions\Planning\PlacementPeriod;
use App\Modules\Sessions\Planning\Seance;
use App\Modules\Sessions\Public\Paperwork;
use App\Modules\Sessions\Sessions\TrainingSession;
use App\Modules\Sessions\Trainers\Trainers;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Str;

/**
 * Who follows which booklet: a booklet is the parcours of a person in a
 * dossier (spec 2026-11-30, § 11 bis 1), reached by sessions.booklets.manage
 * on its scope - « Ses fiches » (responsible or creator of the dossier),
 * « Ses DAS » (DAS of the session; of an alternance contract, DAS of the dossier too), « Ses séances » (a session where the
 * trainer linked to the user has a séance not cancelled), « Tout ». Only live enrolments
 * (enrolled, confirmed, left) of a dossier out of the trash, whose profile
 * has a part: the training of the session has the booklet switch (centre),
 * the dossier an alternance contract (company) or the session a placement
 * period (placement); and, whatever the profile became (switch off,
 * enrolment cancelled), any enrolment of a parcours with a saved page,
 * mark or company visit, read only.
 *
 * An alternance contract is enough, before any enrolment and after it
 * (spec 2026-12-20 « depuis la séance » § 9): its parcours is a row without
 * session of the same source, reached by the dossier. A cancelled dossier
 * opens nothing; what was begun stays readable.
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
        $query = Enrolment::query()->fromSub(self::source(), 'enrolments')
            ->whereIn('enrolments.dossier_id', Dossier::query()->select('id'))
            ->where(fn (Builder $q) => $q
                ->where(fn (Builder $live) => $live
                    ->whereIn('enrolments.status', Attendances::ATTENDING)
                    ->where(fn (Builder $part) => $part
                        ->whereIn('enrolments.training_session_id', TrainingSession::withTrashed()
                            ->whereIn('training_id', app(Trainings::class)->withFollowUpBooklet())->select('id'))
                        ->orWhereIn('enrolments.dossier_id', Paperwork::alternanceDossierIds())
                        // A session (out of the trash) with a placement period: the placement part.
                        ->orWhereIn('enrolments.training_session_id', PlacementPeriod::query()->live()
                            ->whereIn('training_session_id', TrainingSession::query()->select('id'))->select('training_session_id'))))
                ->orWhere('enrolments.contract_open', true)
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

        return self::scope($query, $user)->select('enrolments.dossier_id', 'enrolments.person_id')->groupBy('enrolments.dossier_id', 'enrolments.person_id');
    }

    /**
     * The rows of $query (columns enrolments.dossier_id and
     * enrolments.training_session_id) on the scope of the user's right.
     *
     * @template T of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<T>  $query
     * @return Builder<T>
     */
    public static function scope(Builder $query, User $user): Builder
    {
        return match (Scopes::of($user, Permissions::BOOKLETS_MANAGE)) {
            null => $query->whereRaw('false'),
            AccessScope::All => $query,
            AccessScope::Own => $query->whereIn('enrolments.dossier_id', Dossier::query()->select('id')->where(fn (Builder $q) => $q
                ->where('responsible_user_id', $user->getKey())->orWhere('created_by', $user->getKey()))),
            AccessScope::Das => $query->where(fn (Builder $q) => $q
                ->whereIn('enrolments.training_session_id', TrainingSession::withTrashed()->whereIn('das_id', UserDas::ids($user))->select('id'))
                ->orWhere(fn (Builder $contract) => $contract->whereNull('enrolments.training_session_id')
                    ->whereIn('enrolments.dossier_id', Dossier::query()->whereIn('das_id', UserDas::ids($user))->select('id')))),
            AccessScope::Trainer => ($trainer = Trainers::forUser($user)) === null
                ? $query->whereRaw('false')
                // As the apprenticeship booklet (Admission::trainerDossierIds): a cancelled séance does not count.
                : $query->whereIn('enrolments.training_session_id', Seance::query()
                    ->where('trainer_id', $trainer->id)->where('status', '<>', Seance::CANCELLED)->select('training_session_id')),
        };
    }

    /** The enrolments, then the apprentice of each alternance contract (no session; open unless the dossier is cancelled). */
    private static function source(): QueryBuilder
    {
        $contracts = Dossier::query()->joinSub(Paperwork::alternanceParcours(), 'contracts', 'contracts.dossier_id', '=', 'dossiers.id')
            ->select('dossiers.tenant_id', 'contracts.dossier_id', 'contracts.person_id')
            ->selectRaw('null::uuid as training_session_id, null::varchar as status, dossiers.status <> ? as contract_open', [DossierStatus::Cancelled->value]);

        return Enrolment::query()->select('tenant_id', 'dossier_id', 'person_id', 'training_session_id', 'status')
            ->selectRaw('false as contract_open')->unionAll($contracts)->toBase();
    }

    public static function allows(User $user, string $dossierId, string $personId): bool
    {
        if (! Str::isUuid($dossierId) || ! Str::isUuid($personId)) {
            return false;
        }

        return self::parcours($user)->where('enrolments.dossier_id', $dossierId)->where('enrolments.person_id', $personId)->exists();
    }
}
