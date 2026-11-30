<?php

namespace App\Modules\Sessions\Booklets;

use App\Modules\Core\Users\User;
use App\Modules\Sessions\Permissions;
use App\Modules\Sessions\Public\FollowUpBooklets;

/**
 * The follow-up booklet of a parcours as one screen shows it: the « Livret »
 * tab of the trainee's « Suivi » page and the Formation › Livrets page use
 * this one builder. Its sub-tabs follow the profile: « centre » (centre part,
 * or centre pages already saved, read only), « entreprise » (the company
 * months of the apprenticeship booklet, given by Admissions through
 * FollowUpBooklets::companyPart, when the viewer may follow it) and
 * « grille ». Only the asked sub-tab's data is read. Null when the viewer
 * may not follow booklets, the parcours is out of his scope or (with
 * $requirePart, the « Suivi » tab) the trainee has no booklet; the Livrets
 * page still opens a listed parcours without part on its grid.
 */
final class BookletView
{
    public const TABS = ['centre', 'entreprise', 'grille'];

    /**
     * @return array{dossier_id: string, person_id: string, parts: array{centre: bool, company: bool, placement: bool}, centre: array{shown: bool, editable: bool}, tabs: list<string>, tab: string, months: list<array<string, mixed>>, grid: ?array<string, mixed>, company: ?array<string, mixed>}|null
     */
    public static function for(string $dossierId, string $personId, User $viewer, ?string $asked, bool $requirePart = true): ?array
    {
        if (! $viewer->can(Permissions::BOOKLETS_MANAGE) || ! BookletAccess::allows($viewer, $dossierId, $personId)) {
            return null;
        }
        $parts = BookletProfile::of($dossierId, $personId);
        $centre = ['shown' => $parts['centre'] || CentrePages::hasSaved($dossierId, $personId), 'editable' => $parts['centre']];
        if ($requirePart && ! $centre['shown'] && ! $parts['company'] && ! $parts['placement']) {
            return null;
        }
        // Only the apprentice of the contract has a company part; Admissions says whether the viewer follows it.
        $company = $parts['company'] ? FollowUpBooklets::companyPart($dossierId, $personId, $viewer, $asked === 'entreprise') : null;
        $tabs = array_values(array_filter(self::TABS, fn (string $t) => match ($t) {
            'centre' => $centre['shown'],
            'entreprise' => $company !== null,
            default => true,
        }));
        $tab = $asked !== null && in_array($asked, $tabs, true) ? $asked : $tabs[0];
        if ($tab === 'entreprise' && $asked !== 'entreprise') {
            // The first sub-tab by default (no centre part): its months are needed after all.
            $company = FollowUpBooklets::companyPart($dossierId, $personId, $viewer);
        }
        $sides = array_values(array_filter([
            $centre['shown'] ? FollowUpPage::CENTRE : null,
            $parts['company'] ? FollowUpPage::COMPANY : null,
        ]));

        return [
            'dossier_id' => $dossierId,
            'person_id' => $personId,
            'parts' => $parts,
            'centre' => $centre,
            'tabs' => $tabs,
            'tab' => $tab,
            'months' => $tab === 'centre' ? self::centreMonths($dossierId, $personId) : [],
            // The next month with séances, not open yet (« s'ouvre le 1er … »).
            'upcoming' => $tab === 'centre' ? CentrePages::upcoming($dossierId, $personId) : null,
            'grid' => $tab === 'grille' ? app(FollowUpGrid::class)->tree($dossierId, $personId, $sides) : null,
            'company' => $company,
        ];
    }

    /**
     * The centre pages with what the learner typed, how he signed, and
     * whether the month is finished and still to visa.
     *
     * @return list<array<string, mixed>>
     */
    private static function centreMonths(string $dossierId, string $personId): array
    {
        $learner = CentrePages::learner($dossierId, $personId);
        $empty = ['entries' => array_fill_keys(array_keys(CentrePages::WEEKS), null), 'signed' => null, 'at' => null];
        $current = CentrePages::today()->format('Y-m');

        return array_map(fn (array $m) => [
            ...$m,
            'learner' => $learner[$m['month']] ?? $empty,
            'to_visa' => $m['month'] < $current && $m['page']['visa'] === null,
        ], CentrePages::months($dossierId, $personId));
    }
}
