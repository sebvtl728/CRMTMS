<?php

namespace App\Modules\Sessions\Public;

use App\Modules\Core\Tenancy\TenantStorage;
use App\Modules\Core\Users\User;
use App\Modules\Sessions\Booklets\CentrePages;
use App\Modules\Sessions\Booklets\ClaimImport;
use App\Modules\Sessions\Booklets\FollowUpEvaluation;
use App\Modules\Sessions\Booklets\FollowUpGrid;
use App\Modules\Sessions\Booklets\FollowUpPage;
use App\Modules\Sessions\Booklets\LinkImport;
use App\Modules\Sessions\Booklets\PageImport;
use App\Modules\Sessions\Booklets\VisitImport;
use App\Modules\Sessions\Enrolments\Enrolment;
use App\Modules\Sessions\Sessions\TrainingSession;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The follow-up booklet seen from the other modules (Admissions: the centre
 * part of the apprenticeship booklet lives here since spec 2026-11-30 § 6),
 * and the company part of the apprenticeship booklet (module Admissions)
 * shown in the booklet screens of Sessions: Admissions registers a closure
 * returning it (or null) for a dossier, a person and the viewer. Access to
 * the follow-up booklet is the caller's: nothing here checks a right.
 */
final class FollowUpBooklets
{
    /** @var Closure(string, string, User, bool): ?array<string, mixed>|null */
    private ?Closure $companyPart = null;

    /** @var list<Closure(list<string>): list<string>> */
    private array $drawingChecks = [];

    /** @var list<Closure(string, string, string): void> */
    private array $onSiteSigned = [];

    /**
     * Called after commit when the trainee signs a centre page on the
     * trainer's screen (Admissions closes the apprenticeship link of the
     * month when nothing is left for it to sign).
     *
     * @param  Closure(string, string, string): void  $listener  dossier id, person id, month 'Y-m'
     */
    public static function registerOnSiteSigned(Closure $listener): void
    {
        self::registry()->onSiteSigned[] = $listener;
    }

    public static function centreSignedOnSite(string $dossierId, string $personId, string $month): void
    {
        foreach (self::registry()->onSiteSigned as $listener) {
            $listener($dossierId, $personId, $month);
        }
    }

    /**
     * How the trainee signed the centre page of a month, as the trainer's
     * screen says it (« Signé sur place le … », « Signé en ligne le … »,
     * « Signé sur papier »), null when he did not.
     */
    public static function centreSignature(string $dossierId, string $personId, string $month): ?string
    {
        $page = CentrePages::learner($dossierId, $personId)[$month] ?? null;

        return match ($page['signed'] ?? null) {
            CentrePages::ON_SITE => 'Signé sur place le '.$page['at'],
            CentrePages::ONLINE => 'Signé en ligne le '.$page['at'],
            CentrePages::PAPER => 'Signé sur papier',
            default => null,
        };
    }

    /**
     * Admissions tells what the « Entreprise » sub-tab of a trainee's booklet
     * shows (the company months of his apprenticeship booklet: candidature
     * header, months, links, PDF), or null when the viewer may not follow
     * it (Admissions' access rules). Asked for the apprentice of an
     * alternance dossier only; $withMonths false when the sub-tab is not
     * the one shown (months may then be left empty).
     *
     * @param  Closure(string, string, User, bool): ?array<string, mixed>  $part  dossier id, person id, viewer, with months
     */
    public static function registerCompanyPart(Closure $part): void
    {
        self::registry()->companyPart = $part;
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function companyPart(string $dossierId, string $personId, User $viewer, bool $withMonths = true): ?array
    {
        $part = self::registry()->companyPart;

        return $part === null ? null : $part($dossierId, $personId, $viewer, $withMonths);
    }

    /**
     * The centre pages of a parcours (as CentrePages::months) with what the
     * trainee typed and his signature on each.
     *
     * @return list<array{month: string, label: string, minutes: int, page: array{observations: array<string, ?string>, visa: ?array{by: ?string, at: string}, entries: array<string, ?string>, trainee: array{signed_at: ?CarbonImmutable, signer_name: ?string, signature_path: ?string, paper: bool}}}>
     */
    public static function centreMonths(string $dossierId, string $personId, bool $whole = false): array
    {
        $trainee = CentrePages::traineeParts($dossierId, $personId);
        $empty = ['entries' => array_fill_keys(array_keys(CentrePages::WEEKS), null), 'signed_at' => null, 'signer_name' => null, 'signature_path' => null, 'paper' => false];

        return array_map(function (array $m) use ($trainee, $empty): array {
            $t = $trainee[$m['month']] ?? $empty;
            $entries = $t['entries'];
            unset($t['entries']);

            return [...$m, 'page' => [...$m['page'], 'entries' => $entries, 'trainee' => $t]];
        }, CentrePages::months($dossierId, $personId, $whole));
    }

    /**
     * @param  array<string, mixed>  $weeks  w1, w2, w3, w45
     *
     * @throws ValidationException
     */
    public static function saveCentreObservations(string $dossierId, string $personId, string $month, array $weeks, User $by): void
    {
        CentrePages::saveObservations($dossierId, $personId, $month, $weeks, $by);
    }

    public static function centreVisa(string $dossierId, string $personId, string $month, User $by): void
    {
        CentrePages::visa($dossierId, $personId, $month, $by);
    }

    public static function centreUnvisa(string $dossierId, string $personId, string $month, User $by): void
    {
        CentrePages::unvisa($dossierId, $personId, $month, $by);
    }

    /**
     * The trainee's weeks typed on a centre page (merged); false once signed.
     *
     * @param  array<string, mixed>  $weeks
     *
     * @throws ValidationException
     */
    public static function saveCentreEntries(string $dossierId, string $personId, string $month, array $weeks, string $field = 'entries'): bool
    {
        return CentrePages::saveEntries($dossierId, $personId, $month, $weeks, $field);
    }

    /**
     * @param  array{signed_at: CarbonImmutable, signature_path: string, signer_name: ?string, ip: string, agent: string, link_id: ?string}  $signature
     */
    public static function signCentre(string $dossierId, string $personId, string $month, array $signature): bool
    {
        return CentrePages::signTrainee($dossierId, $personId, $month, $signature);
    }

    public static function centrePaper(string $dossierId, string $personId, string $month, User $by): bool
    {
        return CentrePages::markTraineePaper($dossierId, $personId, $month, $by);
    }

    /**
     * The centre marks of a parcours by skill key (whatever the grid shown).
     *
     * @return array<string, string>
     */
    public static function centreMarks(string $dossierId, string $personId): array
    {
        if (! Str::isUuid($dossierId) || ! Str::isUuid($personId)) {
            return [];
        }

        return FollowUpEvaluation::query()->where('dossier_id', $dossierId)->where('person_id', $personId)
            ->where('side', FollowUpPage::CENTRE)->whereNull('placement_period_id')->pluck('level', 'skill_key')->all();
    }

    /**
     * The competence grid of a parcours with the columns asked (centre, company).
     *
     * @param  list<string>  $sides
     * @return array{types: list<array{title: string, competences: list<array{title: string, skills: list<array<string, ?string>>}>}>, orphans: int}
     */
    public static function grid(string $dossierId, string $personId, array $sides = [FollowUpPage::CENTRE]): array
    {
        return app(FollowUpGrid::class)->tree($dossierId, $personId, $sides);
    }

    /**
     * Sets (or clears) the centre mark of a skill of the parcours' grid.
     *
     * @throws ValidationException
     */
    public static function setGrid(string $dossierId, string $personId, string $key, ?string $level, User $by): void
    {
        app(FollowUpGrid::class)->set($dossierId, $personId, $key, FollowUpPage::CENTRE, $level, $by);
    }

    /**
     * Takes over the centre pages and marks of an older booklet (idempotent,
     * see PageImport).
     *
     * @param  list<array<string, mixed>>  $pages
     * @param  list<array{skill_key: string, level: string, updated_by: ?string, created_at: mixed, updated_at: mixed}>  $marks
     * @return array{pages: int, marks: int}
     */
    public static function importCentre(string $dossierId, string $personId, array $pages, array $marks): array
    {
        return PageImport::run($dossierId, $personId, FollowUpPage::CENTRE, $pages, $marks);
    }

    /**
     * Takes over the company pages and marks of the apprenticeship booklet
     * (idempotent, see PageImport): `trainee_*` and `tutor_*` signatures.
     *
     * @param  list<array<string, mixed>>  $pages  month ('Y-m-d'), PageImport::PAGE_FIELDS, created_at, updated_at
     * @param  list<array{skill_key: string, level: string, updated_by: ?string, created_at: mixed, updated_at: mixed}>  $marks
     * @return array{pages: int, marks: int}
     */
    public static function importCompany(string $dossierId, string $personId, array $pages, array $marks): array
    {
        return PageImport::run($dossierId, $personId, FollowUpPage::COMPANY, $pages, $marks);
    }

    /**
     * Takes over the links of the apprenticeship booklet, same ids and token
     * hashes, on the company page of their month (see LinkImport).
     *
     * @param  list<array{id: string, month: string, signer: string, person_id: string, email: ?string, signer_name: ?string, token_hash: string, expires_at: mixed, sent_at: mixed, closed_at: mixed, email_status: string, code_hash: ?string, code_expires_at: mixed, code_sent_at: mixed, code_tries: int, created_by: ?string, created_at: mixed, updated_at: mixed}>  $links  signer `trainee` | `tutor`
     */
    public static function importLinks(string $dossierId, string $personId, array $links): int
    {
        return LinkImport::run($dossierId, $personId, $links);
    }

    /**
     * Takes over the company visits, same ids (see VisitImport).
     *
     * @param  list<array{id: string, visited_on: string, points: ?string, trainer_user_id: ?string, created_by: ?string, updated_by: ?string, created_at: mixed, updated_at: mixed, deleted_at: mixed}>  $visits
     */
    public static function importVisits(string $dossierId, string $personId, array $visits): int
    {
        return VisitImport::run($dossierId, $personId, $visits);
    }

    /**
     * Takes over the automatic sends claimed by the apprenticeship booklet
     * under the company page of their month (see ClaimImport).
     *
     * @param  list<array{kind: string, month: string, occurrence: string, sent_at: mixed}>  $claims
     */
    public static function importClaims(string $dossierId, string $personId, array $claims): int
    {
        return ClaimImport::run($dossierId, $personId, $claims);
    }

    /**
     * The trainings of the sessions the person is (or was) enrolled in, in the dossier.
     *
     * @return list<string>
     */
    public static function trainingIds(string $dossierId, string $personId): array
    {
        if (! Str::isUuid($dossierId) || ! Str::isUuid($personId)) {
            return [];
        }

        return TrainingSession::withTrashed()
            ->whereIn('id', Enrolment::query()->where('dossier_id', $dossierId)->where('person_id', $personId)->select('training_session_id'))
            ->whereNotNull('training_id')->distinct()->pluck('training_id')->all();
    }

    /**
     * Another module tells which signature drawings it still shows (the
     * apprenticeship booklet shares the apprentice's drawing of a month with
     * the centre page), so that none is deleted while a page refers to it.
     *
     * @param  Closure(list<string>): list<string>  $inUse  paths => those still referred to
     */
    public static function registerDrawingsInUse(Closure $inUse): void
    {
        self::registry()->drawingChecks[] = $inUse;
    }

    /**
     * Deletes the drawings no follow-up page nor any registered module refers
     * to any more (call it after clearing the rows that held them).
     *
     * @param  list<string|null>  $paths
     */
    public static function deleteUnusedDrawings(array $paths): void
    {
        $paths = array_values(array_unique(array_filter($paths)));
        if ($paths === []) {
            return;
        }
        $used = FollowUpPage::query()->where(fn ($q) => $q->whereIn('trainee_signature_path', $paths)->orWhereIn('tutor_signature_path', $paths))
            ->get(['trainee_signature_path', 'tutor_signature_path']);
        $kept = [...$used->pluck('trainee_signature_path')->all(), ...$used->pluck('tutor_signature_path')->all()];
        foreach (self::registry()->drawingChecks as $check) {
            $kept = [...$kept, ...$check($paths)];
        }
        $gone = array_values(array_diff($paths, array_filter($kept)));
        if ($gone !== []) {
            Storage::disk(TenantStorage::DISK)->delete($gone);
        }
    }

    private static function registry(): self
    {
        if (! app()->bound(self::class)) {
            app()->singleton(self::class, fn () => new self);
        }

        return app(self::class);
    }
}
