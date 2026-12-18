<?php

namespace App\Modules\Admissions\Todo;

use App\Modules\Admissions\ApiReceptions\ApiReception;
use App\Modules\Admissions\ApiReceptions\ReceptionReview;
use App\Modules\Admissions\AdmissionsVisibility;
use App\Modules\Admissions\Candidatures\Candidature;
use App\Modules\Admissions\Candidatures\CandidatureListQuery;
use App\Modules\Admissions\Candidatures\CandidatureStatus;
use App\Modules\Admissions\InfoMeetings\InfoMeeting;
use App\Modules\Admissions\InfoMeetings\InfoMeetingEntry;
use App\Modules\Admissions\InfoMeetings\InfoMeetingFollowUp;
use App\Modules\Admissions\Permissions;
use App\Modules\Catalogue\Trainings;
use App\Modules\Core\Todo\TodoSources;
use App\Modules\Core\Users\User;
use App\Modules\Crm\Public\Fiches;
use App\Modules\Sessions\Public\Admission;

/** What Admissions declares to « À traiter » (2026-11-22). */
final class AdmissionsTodo
{
    /** The rows of the dossier list, at most. */
    public const DOSSIER_TO_CREATE_ROWS = 20;

    public const DOSSIER_TO_CREATE_URL = '/admissions/candidatures?dossier='.CandidatureListQuery::TO_CREATE;

    public static function register(): void
    {
        TodoSources::register('admissions.identified', 'Admissions', 'Candidatures à traiter (identifiées)', Permissions::CANDIDATURES_VIEW,
            fn (User $u): int => AdmissionsVisibility::candidatures(Candidature::query(), $u)
                ->where('candidatures.status', CandidatureStatus::Identified->value)->count(),
            fn (User $u): string => '/admissions/candidatures?status='.CandidatureStatus::Identified->value);
        // A decision put off after the interview: to come back to (admit or reject).
        TodoSources::register('admissions.on_hold', 'Admissions', 'Candidatures en attente de décision', Permissions::CANDIDATURES_VIEW,
            fn (User $u): int => AdmissionsVisibility::candidatures(Candidature::query(), $u)
                ->where('candidatures.status', CandidatureStatus::OnHold->value)->count(),
            fn (): string => '/admissions/candidatures?etape='.CandidatureStatus::OnHold->value);
        // The sender of a positioning test is alerted once the candidate has sent it back, until the interview.
        TodoSources::register('admissions.positioning_received', 'Admissions', 'Tests de positionnement reçus (que vous avez envoyés)', Permissions::CANDIDATURES_VIEW,
            fn (User $u): int => CandidatureListQuery::build($u, CandidatureListQuery::filters(self::receivedFilters($u)))->reorder()->count(),
            fn (User $u): string => '/admissions/candidatures?'.http_build_query(self::receivedFilters($u)));
        // Who may create the dossier of an admitted candidate (often not the candidature's author).
        TodoSources::register('admissions.dossier_to_create', 'Admissions', 'Candidats admis : dossier à créer', Permissions::CANDIDATURES_UPDATE,
            fn (User $u): int => self::dossiersToCreate($u),
            fn (): string => self::DOSSIER_TO_CREATE_URL,
            fn (User $u): bool => Admission::dossierCreationDasIds($u) !== []);
        TodoSources::register('admissions.info_meeting_entries', 'Admissions', 'Fiches d\'info collective à vérifier', Permissions::INFO_MEETINGS_VALIDATE,
            fn (User $u): int => InfoMeetingEntry::query()->where('status', InfoMeetingEntry::PENDING)
                ->whereIn('info_meeting_id', AdmissionsVisibility::infoMeetings(InfoMeeting::query(), $u, Permissions::INFO_MEETINGS_VALIDATE)->select('info_meetings.id'))
                ->count(),
            fn (User $u): string => '/admissions/infos-collectives?when=past');
        TodoSources::register('admissions.api_receptions', 'Admissions', "Candidatures reçues par l'API à vérifier", Permissions::API_RECEPTIONS_REVIEW,
            fn (User $u): int => ReceptionReview::visible(ApiReception::query(), $u)->where('status', ApiReception::PENDING)->count(),
            fn (User $u): string => '/admissions/recues-api');
        // After a meeting: present candidates still to test, absent ones neither moved nor reminded.
        TodoSources::register('admissions.info_meeting_follow_up', 'Admissions', 'Suite des infos collectives (tests à envoyer, absents à relancer)', Permissions::INFO_MEETINGS_MANAGE,
            fn (User $u): int => InfoMeetingFollowUp::todo($u),
            fn (User $u): string => '/admissions/infos-collectives?when=past');
    }

    /** Admitted candidatures without a live dossier that $user may create: the query of the linked list. */
    public static function dossiersToCreate(User $u): int
    {
        return CandidatureListQuery::build($u, CandidatureListQuery::filters(['dossier' => CandidatureListQuery::TO_CREATE]))->reorder()->count();
    }

    /**
     * The newest admitted candidates whose dossier $user may create, as rows of
     * the dossier list (name, training, link to the candidature): 3 queries.
     *
     * @return list<array{label: string, detail: ?string, href: string}>
     */
    public static function dossierToCreateRows(User $u, int $limit = self::DOSSIER_TO_CREATE_ROWS): array
    {
        $rows = CandidatureListQuery::build($u, CandidatureListQuery::filters(['dossier' => CandidatureListQuery::TO_CREATE]))
            ->limit($limit)->get(['candidatures.id', 'candidatures.person_id', 'candidatures.training_id']);
        $people = app(Fiches::class)->personLabels($rows->pluck('person_id')->map(fn ($id) => (string) $id)->all());
        $trainings = app(Trainings::class)->findMany($rows->pluck('training_id')->filter()->map(fn ($id) => (string) $id)->all());

        return $rows->map(fn (Candidature $c): array => [
            'label' => $people[$c->person_id]['label'] ?? 'Candidat',
            'detail' => $c->training_id !== null ? ($trainings[$c->training_id]->title ?? null) : null,
            'href' => '/admissions/candidatures/'.$c->id,
        ])->values()->all();
    }

    /** @return array{etape: string, test_par: string} */
    private static function receivedFilters(User $u): array
    {
        return ['etape' => CandidatureStatus::PositioningReceived->value, 'test_par' => (string) $u->id];
    }
}
