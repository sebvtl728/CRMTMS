<?php

namespace App\Modules\Admissions;

use App\Modules\Admissions\Candidatures\Candidature;
use App\Modules\Admissions\InfoMeetings\InfoMeeting;
use App\Modules\Admissions\InfoMeetings\InfoMeetingDas;
use App\Modules\Core\Access\AccessScope;
use App\Modules\Core\Access\Scopes;
use App\Modules\Core\Users\User;
use App\Modules\Crm\Public\UserDas;
use Illuminate\Database\Eloquent\Builder;

/**
 * Who reaches which candidature: the scope (Scopes) of the requested right,
 * never the name of a role. « Ses fiches » (own): responsible for it or
 * created it; « Ses DAS » (das): its das_id among the DAS he follows. The
 * candidature has its own scope, independent of the CRM's.
 */
final class AdmissionsVisibility
{
    /**
     * @param  Builder<Candidature>  $query
     * @return Builder<Candidature>
     */
    public static function candidatures(Builder $query, User $user, string $permission = Permissions::CANDIDATURES_VIEW): Builder
    {
        $model = $query->getModel();

        return match (Scopes::of($user, $permission)) {
            null, AccessScope::Trainer => $query->whereRaw('false'),
            AccessScope::All => $query,
            AccessScope::Own => $query->where(fn (Builder $q) => $q
                ->where($model->qualifyColumn('responsible_user_id'), $user->getKey())
                ->orWhere($model->qualifyColumn('created_by'), $user->getKey())),
            AccessScope::Das => $query->whereIn($model->qualifyColumn('das_id'), UserDas::ids($user)),
        };
    }

    public static function allows(User $user, string $permission, Candidature $candidature): bool
    {
        return match (Scopes::of($user, $permission)) {
            null, AccessScope::Trainer => false,
            AccessScope::All => true,
            AccessScope::Own => in_array($user->getKey(), [$candidature->responsible_user_id, $candidature->created_by], true),
            AccessScope::Das => in_array($candidature->das_id, UserDas::ids($user), true),
        };
    }

    /**
     * $permission lets the user create (or move) a candidature into DAS
     * $dasId: created by him it is his (own); das: one he follows.
     */
    public static function allowsDas(User $user, string $permission, string $dasId): bool
    {
        return match (Scopes::of($user, $permission)) {
            null, AccessScope::Trainer => false,
            AccessScope::All, AccessScope::Own => true,
            AccessScope::Das => in_array($dasId, UserDas::ids($user), true),
        };
    }

    /**
     * The information meetings $user reaches by $permission: same scopes as
     * the candidatures (own: responsible for it or created it; das: its DAS).
     *
     * @param  Builder<InfoMeeting>  $query
     * @return Builder<InfoMeeting>
     */
    public static function infoMeetings(Builder $query, User $user, string $permission = Permissions::INFO_MEETINGS_VIEW): Builder
    {
        // A DAS switched off hides its meetings from everyone (InfoMeetingDas).
        $enabled = InfoMeetingDas::ids();
        if ($enabled !== null) {
            $query->whereIn('info_meetings.das_id', $enabled);
        }

        return match (Scopes::of($user, $permission)) {
            null, AccessScope::Trainer => $query->whereRaw('false'),
            AccessScope::All => $query,
            AccessScope::Own => $query->where(fn (Builder $q) => $q
                ->where('info_meetings.responsible_user_id', $user->getKey())
                ->orWhere('info_meetings.created_by', $user->getKey())),
            AccessScope::Das => $query->whereIn('info_meetings.das_id', UserDas::ids($user)),
        };
    }

    public static function allowsInfoMeeting(User $user, string $permission, InfoMeeting $meeting): bool
    {
        if (! InfoMeetingDas::enabled($meeting->das_id)) {
            return false;
        }

        return match (Scopes::of($user, $permission)) {
            null, AccessScope::Trainer => false,
            AccessScope::All => true,
            AccessScope::Own => in_array($user->getKey(), [$meeting->responsible_user_id, $meeting->created_by], true),
            AccessScope::Das => in_array($meeting->das_id, UserDas::ids($user), true),
        };
    }

    /** The NIR (custom field of type NIR, « Votre situation »). */
    public static function nir(User $user): bool
    {
        return $user->can(Permissions::SENSITIVE_VIEW);
    }

    /** The interview report PDF: it also prints the RQTH and the adaptation needs, so it needs the three rights. */
    public static function interviewPdf(User $user): bool
    {
        return self::field($user, 'interview_report') && self::field($user, 'rqth') && self::field($user, 'adaptation_needs');
    }

    /** A sensitive field of the candidature (a key of Candidature::SENSITIVE_RIGHTS). */
    public static function field(User $user, string $field): bool
    {
        return $user->can(Candidature::SENSITIVE_RIGHTS[$field]);
    }
}
