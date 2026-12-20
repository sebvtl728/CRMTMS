<?php

namespace App\Modules\Sessions\Booklets;

use App\Modules\Core\Users\User;
use App\Modules\Crm\Public\Fiches;
use App\Modules\Sessions\Booklets\Journal\MonthJournal;
use App\Modules\Sessions\Booklets\Opening\BookletOpening;
use App\Modules\Sessions\Permissions;
use App\Modules\Sessions\Public\Paperwork;
use Carbon\CarbonImmutable;

/**
 * The follow-up booklet of a parcours as one screen shows it: the « Livret »
 * tab of the trainee's « Suivi » page and the Formation › Livrets page use
 * this one builder. Its sub-tabs follow the profile: « ouverture » (the
 * signed opening of the apprenticeship booklet, BookletOpening; first, but
 * never the sub-tab opened by default), « centre » (centre part,
 * or centre pages already saved, read only), « entreprise » (the company
 * months of the apprenticeship booklet, CompanyPages: the apprentice of the
 * contract, or company pages already typed, read only), « visites » (the
 * trainer's company visits, FollowUpVisits), « stage » (one card per
 * placement, PlacementPages::of) and « grille » (read-only company column
 * and one read-only column per placement). Only the asked sub-tab's data is read. Null when the viewer
 * may not follow booklets, the parcours is out of his scope or (with
 * $requirePart, the « Suivi » tab) the trainee has no booklet; the Livrets
 * page still opens a listed parcours without part on its grid.
 */
final class BookletView
{
    public const TABS = ['ouverture', 'centre', 'entreprise', 'visites', 'stage', 'grille'];

    /**
     * @return array{dossier_id: string, person_id: string, parts: array{centre: bool, company: bool, placement: bool}, centre: array{shown: bool, editable: bool}, tabs: list<string>, tab: string, opening: ?array<string, mixed>, months: list<array<string, mixed>>, placements: list<array<string, mixed>>, grid: ?array<string, mixed>, company: ?array<string, mixed>, visits: list<array<string, mixed>>}|null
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
        // Only the apprentice of the contract has a company part; pages typed stay readable once the contract is gone.
        $companyShown = $parts['company'] || CompanyPages::hasSaved($dossierId, $personId);
        $visitsShown = $companyShown || FollowUpVisit::query()->where('dossier_id', $dossierId)->where('person_id', $personId)->exists();
        // An opening begun stays readable whatever the contract became.
        $opening = BookletOpening::bookletOf($dossierId, $personId) !== null || ($companyShown && app(BookletOpening::class)->shown($dossierId, $personId));
        if ($requirePart && ! $opening && ! $centre['shown'] && ! $companyShown && ! $visitsShown && $placements === []) {
            return null;
        }
        $tabs = array_values(array_filter(self::TABS, fn (string $t) => match ($t) {
            'ouverture' => $opening,
            'centre' => $centre['shown'],
            'entreprise' => $companyShown,
            'visites' => $visitsShown,
            'stage' => $placements !== [],
            default => true,
        }));
        $tab = $asked !== null && in_array($asked, $tabs, true) ? $asked : array_values(array_diff($tabs, ['ouverture']))[0];
        $sides = array_values(array_filter([
            $centre['shown'] ? FollowUpPage::CENTRE : null,
            $companyShown ? FollowUpPage::COMPANY : null,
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
            'opening' => $tab === 'ouverture' ? app(BookletOpening::class)->state($dossierId, $personId, $viewer) : null,
            'months' => $tab === 'centre' ? self::centreMonths($dossierId, $personId) : [],
            // The next month with séances, not open yet (« s'ouvre le 1er … »).
            'upcoming' => $tab === 'centre' ? CentrePages::upcoming($dossierId, $personId) : null,
            'placements' => $tab === 'stage' ? self::placementCards($placements, $parts['placement']) : [],
            'grid' => $grid,
            'company' => $companyShown ? self::company($dossierId, $personId, $parts['company'], $tab === 'entreprise') : null,
            // Never a drawing's path on screen.
            'visits' => $tab === 'visites' ? array_map(fn (array $v) => [
                ...$v,
                'tutor' => $v['tutor'] === null ? null : ['at' => $v['tutor']['at'], 'name' => $v['tutor']['name']],
                'trainee' => $v['trainee'] === null ? null : ['at' => $v['trainee']['at'], 'name' => $v['trainee']['name']],
            ], FollowUpVisits::list($dossierId, $personId)) : [],
        ];
    }

    /**
     * The « Entreprise » sub-tab: who signs (the apprentice, the tutor of the
     * contract, the legal representative of a minor, whether each has an
     * e-mail), the employer, the months (only
     * when shown: what the apprentice and the tutor typed, how each signed,
     * their last link, the visa, whether a finished month is still to visa;
     * never a drawing) and the PDF.
     *
     * @return array{header: array{apprentice: string, apprentice_email: bool, tutor: ?string, tutor_email: bool, legal: ?string, legal_email: bool, employer: ?string}, editable: bool, months: list<array<string, mixed>>, pdf_url: ?string}
     */
    private static function company(string $dossierId, string $personId, bool $editable, bool $withMonths): array
    {
        $fiches = app(Fiches::class);
        $contract = $editable ? Paperwork::alternance($dossierId) : null;
        $card = fn (string $type, mixed $id): ?array => is_string($id) ? $fiches->contactCard($type, $id) : null;
        $apprentice = $card('person', $personId);
        $tutor = $card('person', $contract['tutor_person_id'] ?? null);
        $employer = $card('organisation', $contract['employer_organisation_id'] ?? null);
        $current = CentrePages::today()->format('Y-m');
        $state = fn (array $s) => ['status' => $s['status'], 'at' => $s['at'], 'name' => $s['name']];
        $legal = $editable ? CompanyPages::legal($dossierId, $personId) : null;

        return [
            'header' => [
                'apprentice' => (string) ($apprentice['label'] ?? 'Apprenti'),
                'apprentice_email' => is_string($apprentice['email'] ?? null) && $apprentice['email'] !== '',
                'tutor' => $tutor['label'] ?? null,
                'tutor_email' => is_string($tutor['email'] ?? null) && $tutor['email'] !== '',
                'legal' => $legal['name'] ?? null,
                'legal_email' => ($legal['email'] ?? null) !== null,
                'employer' => $employer['label'] ?? null,
            ],
            'editable' => $editable,
            'months' => ! $withMonths ? [] : array_map(fn (array $m) => [
                'month' => $m['month'],
                'label' => $m['label'],
                'to_visa' => $m['month'] < $current && $m['page']['visa'] === null,
                'in_contract' => $m['in_contract'],
                'legal_required' => $m['legal_required'],
                'page' => [...$m['page'], 'trainee' => $state($m['page']['trainee']), 'tutor' => $state($m['page']['tutor']), 'legal' => $state($m['page']['legal'])],
                'links' => $m['links'],
            ], CompanyPages::months($dossierId, $personId)),
            'pdf_url' => $editable ? route('sessions.booklets.company.pdf', [$dossierId, $personId], false) : null,
        ];
    }

    /**
     * The centre pages with their séances, what the learner typed, how he signed, and
     * whether the month is finished and still to visa.
     *
     * @return list<array<string, mixed>>
     */
    private static function centreMonths(string $dossierId, string $personId): array
    {
        $learner = CentrePages::learner($dossierId, $personId);
        $empty = ['entries' => array_fill_keys(array_keys(CentrePages::WEEKS), null), 'signed' => null, 'at' => null];
        $current = CentrePages::today()->format('Y-m');
        $today = CentrePages::today()->toDateString();
        $journals = MonthJournal::forMany([['dossier_id' => $dossierId, 'person_id' => $personId]])[BookletProfile::key($dossierId, $personId)] ?? [];

        return array_map(fn (array $m) => [
            ...$m,
            'journal' => $journals[$m['month']] ?? null,
            // The day of the last séance when it is still to come: no visa before.
            'visa_from' => ($journals[$m['month']]['last'] ?? '') > $today ? $journals[$m['month']]['last'] : null,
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
