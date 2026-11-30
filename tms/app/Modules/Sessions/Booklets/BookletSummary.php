<?php

namespace App\Modules\Sessions\Booklets;

use App\Modules\Core\Users\User;
use App\Modules\Sessions\Enrolments\Enrolment;
use App\Modules\Sessions\Permissions;
use App\Modules\Sessions\Public\FollowUpBooklets;

/**
 * The « Livret » tab of a trainee's « Suivi » page: his booklet's parts,
 * its last months (visaed or not), the finished months to visa and the
 * links to the booklet (and to the apprenticeship booklet of an
 * apprentice). Null when the viewer may not follow booklets, the parcours
 * is out of his scope, or the trainee has no booklet (no part, nothing
 * saved): the tab is then not shown.
 */
final class BookletSummary
{
    /** Months shown in the tab, the most recent first. */
    public const MONTHS = 3;

    /**
     * @return array{url: string, apprenticeship_url: ?string, parts: array{centre: bool, company: bool, placement: bool}, pending: int, months: list<array{month: string, label: string, minutes: int, visaed: bool}>}|null
     */
    public static function for(Enrolment $enrolment, User $viewer): ?array
    {
        $dossierId = (string) $enrolment->dossier_id;
        $personId = (string) $enrolment->person_id;
        if (! $viewer->can(Permissions::BOOKLETS_MANAGE) || ! BookletAccess::allows($viewer, $dossierId, $personId)) {
            return null;
        }
        $parts = BookletProfile::of($dossierId, $personId);
        $centre = $parts['centre'] || CentrePages::hasSaved($dossierId, $personId);
        if (! $centre && ! $parts['company'] && ! $parts['placement']) {
            return null;
        }
        $months = $centre ? CentrePages::months($dossierId, $personId) : [];

        return [
            'url' => route('sessions.booklets.show', ['dossierId' => $dossierId, 'personId' => $personId], false),
            'apprenticeship_url' => FollowUpBooklets::apprenticeshipLink($dossierId, $personId, $viewer),
            'parts' => $parts,
            'pending' => $centre ? (CentrePages::pendingMany([['dossier_id' => $dossierId, 'person_id' => $personId]])[BookletProfile::key($dossierId, $personId)] ?? 0) : 0,
            'months' => array_map(fn (array $m) => [
                'month' => $m['month'],
                'label' => $m['label'],
                'minutes' => $m['minutes'],
                'visaed' => $m['page']['visa'] !== null,
            ], array_slice($months, 0, self::MONTHS)),
        ];
    }
}
