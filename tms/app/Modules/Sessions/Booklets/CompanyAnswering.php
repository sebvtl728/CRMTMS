<?php

namespace App\Modules\Sessions\Booklets;

use App\Exceptions\UserFacingHttpException;
use App\Modules\Catalogue\Trainings;
use App\Modules\Core\Tenancy\TenantContext;
use App\Modules\Crm\Public\Fiches;
use App\Modules\Sessions\Booklets\Journal\MonthJournal;
use App\Modules\Sessions\Public\FollowUpBooklets;
use App\Modules\Sessions\Public\Paperwork;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * What the apprentice and the tutor do by their monthly link of the
 * apprenticeship booklet (the company page of a month): read their page,
 * save what they type (merged, as they type), receive a code by e-mail and
 * sign with a drawing (LinkSigning). The request is the one of the
 * apprenticeship booklet before the switch (entries.<company|centre>.<week>,
 * observations.<week>, marks), so that a page opened before the update still
 * saves. The apprentice writes his weeks on the company page and on the
 * centre page of the month (when the centre lists it), and his signature
 * covers both (a centre page signed first, on site or on paper, is skipped)
 * then sends the next signer his link: the legal representative of a minor
 * (who reads the company page and signs, nothing else), then the tutor (the
 * tutor at once when the legal representative has no address: he does not
 * wait). The tutor writes his observations and the company column of the
 * grid. Neither sees the centre page nor anything of the candidature.
 */
final class CompanyAnswering
{
    public function __construct(
        private readonly Fiches $fiches,
        private readonly Trainings $trainings,
        private readonly FollowUpGrid $grid,
        private readonly FollowUpLinks $links,
        private readonly LinkSigning $signing,
    ) {}

    /**
     * The props of the public page.
     *
     * @return array<string, mixed>
     */
    public function view(FollowUpLink $link): array
    {
        $page = FollowUpPage::query()->findOrFail($link->follow_up_page_id);
        $contract = Paperwork::alternance($page->dossier_id) ?? abort(404);
        $isTutor = $link->signer === FollowUpLink::TUTOR;
        $isLegal = $link->signer === FollowUpLink::LEGAL;
        $month = $page->month?->format('Y-m') ?? abort(404);
        $apprentice = $this->fiches->contactCard('person', $page->person_id);
        $initial = mb_substr((string) ($apprentice['last_name'] ?? ''), 0, 1);
        $employerId = $contract['employer_organisation_id'] ?? null;
        $trainingId = $contract['training_id'] ?? null;

        $pages = [[
            'place' => FollowUpPage::COMPANY,
            'entries' => self::weeks($page->entries),
            'signed' => null,
            // The legal representative reads what the tutor wrote too (when the tutor signed first).
            'observations' => $isTutor || $isLegal ? self::weeks($page->observations) : null,
        ]];
        if ($link->signer === FollowUpLink::TRAINEE && CompanyPages::centreListed($page->dossier_id, $page->person_id, $month)) {
            $journal = MonthJournal::one($page->dossier_id, $page->person_id, $month);
            $pages[] = [
                'place' => FollowUpPage::CENTRE,
                // What the trainer wrote on the séances (and by week): read before signing, its fingerprint sent back.
                'journal' => ['rows' => MonthJournal::shown($journal['rows']), 'added' => MonthJournal::shown($journal['added']),
                    'pending' => $journal['pending'], 'signed' => $journal['signed'], 'fingerprint' => $journal['fingerprint']],
                'trainer' => CentrePages::observations($page->dossier_id, $page->person_id, $month),
                'entries' => CentrePages::traineeParts($page->dossier_id, $page->person_id)[$month]['entries'] ?? self::weeks(null),
                // A centre page signed already (on site, on paper) is shown read only.
                'signed' => FollowUpBooklets::centreSignature($page->dossier_id, $page->person_id, $month),
                'observations' => null,
            ];
        }

        return [
            'state' => 'open',
            'part' => FollowUpPage::COMPANY,
            'signer' => $link->signer,
            'month_label' => CentrePages::label($page->month),
            'organisme' => (string) (app(TenantContext::class)->current()->name ?? ''),
            'apprentice' => $isTutor
                ? trim(($apprentice['first_name'] ?? '').' '.($initial === '' ? '' : mb_strtoupper($initial).'.'))
                : (string) ($apprentice['label'] ?? ''),
            'employer' => is_string($employerId) ? ($this->fiches->contactCard('organisation', $employerId)['label'] ?? null) : null,
            'training' => is_string($trainingId) ? $this->trainings->find($trainingId)?->title : null,
            'expires_on' => $link->expires_at->setTimezone('Europe/Paris')->format('d/m/Y'),
            'pages' => $pages,
            'grid' => $isTutor ? $this->companyGrid($page) : null,
        ];
    }

    /**
     * Saves what was typed (only the keys of the signer): the apprentice's
     * weeks of each page of the month; the tutor's observations and company
     * marks.
     *
     * @param  array<string, mixed>  $data  entries.<company|centre>.<week> | observations.<week>, marks: list<{key, level}>
     *
     * @throws ValidationException
     */
    public function save(FollowUpLink $link, array $data): void
    {
        DB::transaction(function () use ($link, $data): void {
            [$locked, $page] = $this->lockOpen($link);
            $month = $page->month?->format('Y-m') ?? abort(404);
            if ($locked->signer === FollowUpLink::TRAINEE) {
                $entries = is_array($data['entries'] ?? null) ? $data['entries'] : [];
                if (is_array($entries[FollowUpPage::COMPANY] ?? null)) {
                    CompanyPages::saveEntries($page->dossier_id, $page->person_id, $month, $entries[FollowUpPage::COMPANY], 'entries.company');
                }
                if (is_array($entries[FollowUpPage::CENTRE] ?? null) && CompanyPages::centreListed($page->dossier_id, $page->person_id, $month)) {
                    // Signed already (on site, with the trainer): the centre page is skipped, never rewritten.
                    CentrePages::saveEntries($page->dossier_id, $page->person_id, $month, $entries[FollowUpPage::CENTRE], 'entries.centre');
                }

                return;
            }
            if ($locked->signer !== FollowUpLink::TUTOR) {
                return;
            }
            if (is_array($data['observations'] ?? null)) {
                CompanyPages::saveObservations($page->dossier_id, $page->person_id, $month, $data['observations'], null);
            }
            foreach (is_array($data['marks'] ?? null) ? $data['marks'] : [] as $mark) {
                if (! is_array($mark) || ! is_string($mark['key'] ?? null)) {
                    throw ValidationException::withMessages(['marks' => 'Évaluation invalide.']);
                }
                $level = is_string($mark['level'] ?? null) && $mark['level'] !== '' ? $mark['level'] : null;
                $this->grid->set($page->dossier_id, $page->person_id, $mark['key'], FollowUpPage::COMPANY, $level, null);
            }
        });
    }

    public function sendCode(FollowUpLink $link): void
    {
        $this->signing->sendCode($link, FollowUpMail::COMPANY_CODE, $this->lockOpen(...));
    }

    /**
     * Signs the signer's part: the apprentice's covers the company page and
     * the centre page of the month not signed yet, then sends the tutor his
     * link after the commit (silently skipped when it cannot go); the tutor's
     * covers the company page.
     *
     * @throws ValidationException
     */
    public function sign(FollowUpLink $link, string $code, string $drawing, string $ip, string $agent, ?string $fingerprint = null): void
    {
        $signed = $this->signing->sign($link, $code, $drawing, $this->lockOpen(...), function (FollowUpLink $locked, FollowUpPage $page, string $path) use ($ip, $agent, $fingerprint): void {
            LinkSigning::stamp($page, $locked, $path, $ip, $agent);
            $month = (string) $page->month?->format('Y-m');
            if ($locked->signer === FollowUpLink::TRAINEE && CompanyPages::centreListed($page->dossier_id, $page->person_id, $month)) {
                // The first signature wins: a centre page signed on site (or on paper) keeps its own.
                CentrePages::signTrainee($page->dossier_id, $page->person_id, $month, [
                    'signed_at' => CarbonImmutable::now(), 'signature_path' => $path, 'signer_name' => $locked->signer_name,
                    'ip' => $ip, 'agent' => $agent, 'link_id' => $locked->id, 'fingerprint' => $fingerprint,
                ]);
            }
        });
        match ($link->signer) {
            FollowUpLink::TRAINEE => $this->chainLegal($signed),
            FollowUpLink::LEGAL => $this->chainTutor($signed),
            default => null,
        };
    }

    /**
     * After the apprentice: the legal representative's link for a month he
     * signs (unless open or signed already); without his address, or when he
     * does not sign, the tutor's.
     */
    private function chainLegal(FollowUpPage $page): void
    {
        if (CompanyPages::legalRequired($page) && ! CompanyPages::signedBy($page, FollowUpLink::LEGAL)) {
            if (FollowUpLinks::openFor($page, FollowUpLink::LEGAL) !== null) {
                return;
            }
            try {
                $this->links->send($page, FollowUpLink::LEGAL, null);

                return;
            } catch (UserFacingHttpException) {
                // No address of the legal representative (« À traiter »): the tutor does not wait.
            }
        }
        $this->chainTutor($page);
    }

    /** After the apprentice (or his legal representative): the tutor's link, unless he has one open, signed already, or has no tutor / e-mail. */
    private function chainTutor(FollowUpPage $page): void
    {
        if (FollowUpLinks::openFor($page, FollowUpLink::TUTOR) !== null) {
            return;
        }
        try {
            $this->links->send($page, FollowUpLink::TUTOR, null);
        } catch (UserFacingHttpException) {
            // No tutor, no e-mail or signed on paper already: the trainer sees it on the booklet.
        }
    }

    /**
     * @return array{0: FollowUpLink, 1: FollowUpPage}
     */
    private function lockOpen(FollowUpLink $link): array
    {
        return LinkSigning::lockOpen($link, CompanyPages::signedBy(...), CompanyPages::SIGNED);
    }

    /**
     * The grid with the company level only.
     *
     * @return list<array{title: string, competences: list<array{title: string, skills: list<array{key: string, title: string, level: ?string}>}>}>
     */
    private function companyGrid(FollowUpPage $page): array
    {
        return array_map(fn (array $at) => [
            'title' => $at['title'],
            'competences' => array_map(fn (array $cp) => [
                'title' => $cp['title'],
                'skills' => array_map(fn (array $s) => ['key' => (string) $s['key'], 'title' => (string) $s['title'], 'level' => $s[FollowUpPage::COMPANY] ?? null], $cp['skills']),
            ], $at['competences']),
        ], $this->grid->tree($page->dossier_id, $page->person_id, [FollowUpPage::COMPANY])['types']);
    }

    /**
     * @param  array<string, mixed>|null  $weeks
     * @return array<string, ?string>
     */
    private static function weeks(?array $weeks): array
    {
        $out = [];
        foreach (array_keys(CentrePages::WEEKS) as $week) {
            $out[$week] = is_string($weeks[$week] ?? null) ? $weeks[$week] : null;
        }

        return $out;
    }
}
