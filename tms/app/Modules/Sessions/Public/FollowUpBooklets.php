<?php

namespace App\Modules\Sessions\Public;

use App\Exceptions\UserFacingHttpException;
use App\Modules\Core\Tenancy\TenantStorage;
use App\Modules\Core\Users\User;
use App\Modules\Sessions\Booklets\BookletAccess;
use App\Modules\Sessions\Booklets\CentrePages;
use App\Modules\Sessions\Booklets\ClaimImport;
use App\Modules\Sessions\Booklets\CompanyPdf;
use App\Modules\Sessions\Booklets\FollowUpLink;
use App\Modules\Sessions\Booklets\FollowUpPage;
use App\Modules\Sessions\Booklets\FollowUpVisit;
use App\Modules\Sessions\Booklets\LinkImport;
use App\Modules\Sessions\Booklets\Opening\Commitment;
use App\Modules\Sessions\Booklets\PageImport;
use App\Modules\Sessions\Booklets\SendFollowUpLink;
use App\Modules\Sessions\Booklets\VisitImport;
use App\Modules\Sessions\Enrolments\Enrolment;
use App\Modules\Sessions\Gdpr\BookletAnonymisation;
use App\Modules\Sessions\Permissions;
use App\Modules\Sessions\Sessions\TrainingSession;
use Closure;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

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
    /** @var (Closure(string, string): ?array{file_name: string, data: array<string, mixed>})|null */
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
     * partners, contract, modules and exemptions, planning) and its file
     * name; null when
     * the person is not the apprentice of a contract of the dossier.
     *
     * @param  Closure(string, string): ?array{file_name: string, data: array<string, mixed>}  $header  dossier id, person id
     */
    public static function registerCompanyPdfHeader(Closure $header): void
    {
        self::registry()->companyPdfHeader = $header;
    }

    /**
     * @return array{file_name: string, data: array<string, mixed>}|null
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
     * Sends a link of the apprenticeship booklet queued before the switch
     * (Admissions\Booklet\SendBookletLink) through the follow-up booklet:
     * the link taken over keeps its id and token hash, so the plain token
     * of the old job still opens it. False when no such link is in the base
     * (not taken over).
     */
    public static function sendTakenOverLink(string $linkId, string $token): bool
    {
        if (! Str::isUuid($linkId) || ! FollowUpLink::query()->whereKey($linkId)->exists()) {
            return false;
        }
        SendFollowUpLink::dispatch($linkId, $token);

        return true;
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
     * Of these link ids (of the apprenticeship booklet), those already taken
     * over (same ids).
     *
     * @param  list<string>  $ids
     * @return list<string>
     */
    public static function takenOverLinkIds(array $ids): array
    {
        $ids = array_values(array_filter($ids, fn (string $id) => Str::isUuid($id)));

        return $ids === [] ? [] : FollowUpLink::query()->whereKey($ids)->pluck('id')->map(fn ($id) => (string) $id)->all();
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
     * The company part of one parcours anonymised (the candidature of an
     * apprentice anonymised by Admissions, its 2-year purge included): what
     * the apprentice, the tutor and the legal representative typed and the
     * frozen names, addresses, browsers and drawings of their signatures go,
     * the links of the pages lose their address and name and close, the
     * visits lose their points and signatures on site. Dates, paper flags,
     * visas and marks stay; the centre part stays with the dossier.
     */
    public static function anonymiseCompanyPart(string $dossierId, string $personId): void
    {
        if (Str::isUuid($dossierId) && Str::isUuid($personId)) {
            BookletAnonymisation::scrubCompanyPart($dossierId, $personId);
        }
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
        $kept = [...$kept, ...Commitment::query()->whereIn('signature_path', $paths)->pluck('signature_path')->all()];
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
