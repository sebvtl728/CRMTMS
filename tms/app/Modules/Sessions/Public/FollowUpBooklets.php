<?php

namespace App\Modules\Sessions\Public;

use App\Exceptions\UserFacingHttpException;
use App\Modules\Core\Tenancy\TenantStorage;
use App\Modules\Core\Users\User;
use App\Modules\Sessions\Booklets\BookletAccess;
use App\Modules\Sessions\Booklets\CentrePages;
use App\Modules\Sessions\Booklets\ClaimImport;
use App\Modules\Sessions\Booklets\CompanyPdf;
use App\Modules\Sessions\Booklets\FollowUpEvaluation;
use App\Modules\Sessions\Booklets\FollowUpGrid;
use App\Modules\Sessions\Booklets\FollowUpPage;
use App\Modules\Sessions\Booklets\FollowUpVisit;
use App\Modules\Sessions\Booklets\LinkImport;
use App\Modules\Sessions\Booklets\PageImport;
use App\Modules\Sessions\Booklets\VisitImport;
use App\Modules\Sessions\Enrolments\Enrolment;
use App\Modules\Sessions\Permissions;
use App\Modules\Sessions\Sessions\TrainingSession;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The follow-up booklet seen from the other modules (Admissions: the centre
 * and company parts of the apprenticeship booklet live here since spec
 * 2026-11-30 § 6): the module of the contracts registers what the
 * apprenticeship booklet PDF takes from the candidature. Access to the
 * follow-up booklet is the caller's (url() aside): nothing else here checks
 * a right.
 */
final class FollowUpBooklets
{
    /** @var (Closure(string, string): ?array{file_name: string, data: array<string, mixed>, annexes: list<string>})|null */
    private ?Closure $companyPdfHeader = null;

    /** @var list<Closure(list<string>): list<string>> */
    private array $drawingChecks = [];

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
     * The module of the alternance contracts (Admissions) tells what the
     * apprenticeship booklet PDF takes from the candidature (cover,
     * partners, contract, modules and exemptions, planning, team,
     * director's note, annexes as PDF bytes) and its file name; null when
     * the person is not the apprentice of a contract of the dossier.
     *
     * @param  Closure(string, string): ?array{file_name: string, data: array<string, mixed>, annexes: list<string>}  $header  dossier id, person id
     */
    public static function registerCompanyPdfHeader(Closure $header): void
    {
        self::registry()->companyPdfHeader = $header;
    }

    /**
     * @return array{file_name: string, data: array<string, mixed>, annexes: list<string>}|null
     */
    public static function companyPdfHeader(string $dossierId, string $personId): ?array
    {
        $header = self::registry()->companyPdfHeader;

        return $header === null ? null : $header($dossierId, $personId);
    }

    /**
     * The apprenticeship booklet PDF of the apprentice of the dossier (the
     * caller checks the right).
     *
     * @throws UserFacingHttpException 409 without an alternance contract of this apprentice
     */
    public static function companyPdf(string $dossierId, string $personId): string
    {
        return app(CompanyPdf::class)->render($dossierId, $personId)['pdf'];
    }

    /**
     * The address of the « Entreprise » part of the person's booklet when
     * $user may follow it (sessions.booklets.manage on its scope), else null.
     */
    public static function url(User $user, string $dossierId, string $personId): ?string
    {
        if (! Str::isUuid($dossierId) || ! Str::isUuid($personId)
            || ! $user->can(Permissions::BOOKLETS_MANAGE) || ! BookletAccess::allows($user, $dossierId, $personId)) {
            return null;
        }

        return route('sessions.booklets.show', [$dossierId, $personId, 'partie' => 'entreprise'], false);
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
     * Of these visit ids (of the apprenticeship booklet), those already
     * taken over (same ids, deleted ones too): the RGPD export of the
     * former rows leaves them out.
     *
     * @param  list<string>  $ids
     * @return list<string>
     */
    public static function takenOverVisitIds(array $ids): array
    {
        $ids = array_values(array_filter($ids, fn (string $id) => Str::isUuid($id)));

        return $ids === [] ? [] : FollowUpVisit::withTrashed()->whereKey($ids)->pluck('id')->map(fn ($id) => (string) $id)->all();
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
        $used = FollowUpPage::query()->where(fn ($q) => $q->whereIn('trainee_signature_path', $paths)->orWhereIn('tutor_signature_path', $paths)->orWhereIn('legal_signature_path', $paths))
            ->get(['trainee_signature_path', 'tutor_signature_path', 'legal_signature_path']);
        $visits = FollowUpVisit::withTrashed()->where(fn ($q) => $q->whereIn('tutor_signature_path', $paths)->orWhereIn('trainee_signature_path', $paths))
            ->get(['tutor_signature_path', 'trainee_signature_path']);
        $kept = [
            ...$used->pluck('trainee_signature_path')->all(), ...$used->pluck('tutor_signature_path')->all(), ...$used->pluck('legal_signature_path')->all(),
            ...$visits->pluck('tutor_signature_path')->all(), ...$visits->pluck('trainee_signature_path')->all(),
        ];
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
