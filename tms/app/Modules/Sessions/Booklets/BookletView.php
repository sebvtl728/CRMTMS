<?php

namespace App\Modules\Sessions\Booklets;

use App\Modules\Core\Users\User;
use App\Modules\Sessions\Permissions;
use App\Modules\Sessions\Public\FollowUpBooklets;
use Carbon\CarbonImmutable;

/**
 * The follow-up booklet of a parcours as one screen shows it: the « Livret »
 * tab of the trainee's « Suivi » page and the Formation › Livrets page use
 * this one builder. Its sub-tabs follow the profile: « centre » (centre part,
 * or centre pages already saved, read only), « entreprise » (the company
 * months of the apprenticeship booklet, given by Admissions through
 * FollowUpBooklets::companyPart, when the viewer may follow it), « stage »
 * (one card per placement, PlacementPages::of) and « grille » (one read-only
 * column per placement). Only the asked sub-tab's data is read. Null when the viewer
 * may not follow booklets, the parcours is out of his scope or (with
 * $requirePart, the « Suivi » tab) the trainee has no booklet; the Livrets
 * page still opens a listed parcours without part on its grid.
 */
final class BookletView
{
    public const TABS = ['centre', 'entreprise', 'stage', 'grille'];

    /**
     * @return array{dossier_id: string, person_id: string, parts: array{centre: bool, company: bool, placement: bool}, centre: array{shown: bool, editable: bool}, tabs: list<string>, tab: string, months: list<array<string, mixed>>, placements: list<array<string, mixed>>, grid: ?array<string, mixed>, company: ?array<string, mixed>}|null
     */
    public static function for(string $dossierId, string $personId, User $viewer, ?string $asked, bool $requirePart = true): ?array
    {
        if (! $viewer->can(Permissions::BOOKLETS_MANAGE) || ! BookletAccess::allows($viewer, $dossierId, $personId)) {
            return null;
        }
        $parts = BookletProfile::of($dossierId, $personId);
        $centre = ['shown' => $parts['centre'] || CentrePages::hasSaved($dossierId, $personId), 'editable' => $parts['centre']];
        // The placements: those of his live enrolments, or a page typed (read only).
        $placements = PlacementPages::of($dossierId, $personId);
        if ($requirePart && ! $centre['shown'] && ! $parts['company'] && $placements === []) {
            return null;
        }
        // Only the apprentice of the contract has a company part; Admissions says whether the viewer follows it.
        $company = $parts['company'] ? FollowUpBooklets::companyPart($dossierId, $personId, $viewer, $asked === 'entreprise') : null;
        $tabs = array_values(array_filter(self::TABS, fn (string $t) => match ($t) {
            'centre' => $centre['shown'],
            'entreprise' => $company !== null,
            'stage' => $placements !== [],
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
        $grid = null;
        if ($tab === 'grille') {
            $grid = app(FollowUpGrid::class)->tree($dossierId, $personId, $sides, array_column($placements, 'period_id'));
            $grid['placements'] = array_map(fn (array $p) => ['id' => $p['period_id'], 'label' => $p['label']], $placements);
        }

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
            'placements' => $tab === 'stage' ? self::placementCards($placements, $parts['placement']) : [],
            'grid' => $grid,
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

    /**
     * The cards of the « Stage » sub-tab: dates, entreprise, tutor, state,
     * what the trainee and the tutor wrote, how each signed and their open
     * link (one query for the links).
     *
     * @param  list<array<string, mixed>>  $placements  PlacementPages::of
     * @return list<array<string, mixed>>
     */
    private static function placementCards(array $placements, bool $editable): array
    {
        $pageIds = array_values(array_filter(array_map(fn (array $p) => $p['page']?->id, $placements)));
        $links = $pageIds === [] ? collect() : FollowUpLink::query()->whereIn('follow_up_page_id', $pageIds)
            ->whereNull('closed_at')->where('expires_at', '>', now())->get()->groupBy('follow_up_page_id');
        $day = fn (string $date) => CarbonImmutable::createFromFormat('!Y-m-d', $date, 'Europe/Paris')->format('d/m/Y');
        $at = fn (?CarbonImmutable $moment) => $moment?->setTimezone('Europe/Paris')->format('d/m/Y');

        return array_map(function (array $p) use ($links, $day, $at, $editable): array {
            /** @var FollowUpPage|null $page */
            $page = $p['page'];
            $signature = fn (string $signer) => [
                'status' => $page === null ? null : ($page->{$signer.'_signed_at'} !== null ? 'online' : ($page->{$signer.'_paper'} ? 'paper' : null)),
                'at' => $page === null ? null : $at($page->{$signer.'_signed_at'}),
                // The name frozen at the online signature, never the current tutor.
                'name' => $page?->{$signer.'_signed_at'} === null ? null : $page->{$signer.'_signer_name'},
            ];
            $link = function (string $signer) use ($page, $links, $at, $p): ?array {
                $open = $page === null ? null : $links->get($page->id)?->firstWhere('signer', $signer);
                // A former tutor's link is dead (FollowUpLinks::usable): never shown as pending.
                if ($open !== null && $signer === FollowUpLink::TUTOR && $open->person_id !== ($p['tutor']['id'] ?? null)) {
                    $open = null;
                }

                return $open === null ? null : [
                    'email_status' => $open->email_status,
                    'sent_on' => $at($open->sent_at),
                    'expires_on' => $at($open->expires_at),
                ];
            };

            return [
                'period_id' => $p['period_id'],
                'label' => $p['label'],
                'from' => $day($p['from']),
                'to' => $day($p['to']),
                'host' => $p['host'],
                'tutor' => $p['tutor'],
                'state' => $p['state'],
                'missions' => is_string($page?->entries['missions'] ?? null) ? $page->entries['missions'] : null,
                'appreciation' => is_string($page?->observations['appreciation'] ?? null) ? $page->observations['appreciation'] : null,
                'trainee' => $signature(FollowUpLink::TRAINEE),
                'tutor_signature' => $signature(FollowUpLink::TUTOR),
                'links' => ['trainee' => $link(FollowUpLink::TRAINEE), 'tutor' => $link(FollowUpLink::TUTOR)],
                'editable' => $editable,
            ];
        }, $placements);
    }
}
