<?php

namespace App\Modules\Admissions\Todo;

use App\Modules\Admissions\AdmissionsVisibility;
use App\Modules\Admissions\Candidatures\Candidature;
use App\Modules\Admissions\Candidatures\CandidatureListQuery;
use App\Modules\Admissions\Candidatures\CandidatureStatus;
use App\Modules\Admissions\InfoMeetings\InfoMeeting;
use App\Modules\Admissions\InfoMeetings\InfoMeetingEntry;
use App\Modules\Admissions\Permissions;
use App\Modules\Core\Todo\TodoSources;
use App\Modules\Core\Users\User;

/** What Admissions declares to « À traiter » (2026-11-22). */
final class AdmissionsTodo
{
    public static function register(): void
    {
        TodoSources::register('admissions.identified', 'Admissions', 'Candidatures à traiter (identifiées)', Permissions::CANDIDATURES_VIEW,
            fn (User $u): int => AdmissionsVisibility::candidatures(Candidature::query(), $u)
                ->where('candidatures.status', CandidatureStatus::Identified->value)->count(),
            fn (User $u): string => '/admissions/candidatures?status='.CandidatureStatus::Identified->value);
        // The sender of a positioning test is alerted once the candidate has sent it back, until the interview.
        TodoSources::register('admissions.positioning_received', 'Admissions', 'Tests de positionnement reçus (que vous avez envoyés)', Permissions::CANDIDATURES_VIEW,
            fn (User $u): int => CandidatureListQuery::build($u, CandidatureListQuery::filters(self::receivedFilters($u)))->reorder()->count(),
            fn (User $u): string => '/admissions/candidatures?'.http_build_query(self::receivedFilters($u)));
        TodoSources::register('admissions.info_meeting_entries', 'Admissions', 'Fiches d\'info collective à vérifier', Permissions::CANDIDATURES_UPDATE,
            fn (User $u): int => InfoMeetingEntry::query()->where('status', InfoMeetingEntry::PENDING)
                ->whereIn('info_meeting_id', AdmissionsVisibility::infoMeetings(InfoMeeting::query(), $u, Permissions::CANDIDATURES_UPDATE)->select('info_meetings.id'))
                ->count(),
            fn (User $u): string => '/admissions/infos-collectives?when=past');
    }

    /** @return array{etape: string, test_par: string} */
    private static function receivedFilters(User $u): array
    {
        return ['etape' => CandidatureStatus::PositioningReceived->value, 'test_par' => (string) $u->id];
    }
}
