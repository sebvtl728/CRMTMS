<?php

namespace App\Modules\Sessions\Booklets;

use App\Exceptions\UserFacingHttpException;
use App\Modules\Core\Tenancy\TenantUrl;
use App\Modules\Core\Users\User;
use App\Modules\Crm\Public\Fiches;
use App\Modules\Sessions\Dossiers\Dossier;
use App\Modules\Sessions\Public\Paperwork;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The personal links of the follow-up booklet: one per page and signer
 * (trainee or tutor) open at a time, 40 random characters of which only the
 * SHA-256 is kept, valid 30 days of Paris; the recipient is the e-mail of
 * the person's fiche at the sending, frozen on the link. Placement pages
 * (the trainee, then the tutor of the period once the trainee signed) and
 * company pages of the apprenticeship booklet (the apprentice, the tutor of
 * the alternance contract, who does not wait for the apprentice; and the
 * legal representative of a minor apprentice, after the apprentice: the
 * address of the candidature, frozen on a link that carries the
 * apprentice's person_id, since he is not a person of the CRM).
 */
final class FollowUpLinks
{
    public const VALID_DAYS = 30;

    /** The public pages of the links: placement pages; any valid link opens by both prefixes. */
    public const PUBLIC_PATH = 'livret-suivi';

    /** The public pages of the company links (the address of the apprenticeship booklet, kept). */
    public const COMPANY_PATH = 'livret';

    public const NO_EMAIL_TRAINEE = 'Ajoutez l\'e-mail du stagiaire sur sa fiche.';

    public const NO_EMAIL_TUTOR = 'Ajoutez l\'e-mail du tuteur sur sa fiche.';

    public const NO_TUTOR = 'Indiquez le tuteur du stage.';

    public const TRAINEE_FIRST = 'Le stagiaire n\'a pas encore signé.';

    public const NO_EMAIL_APPRENTICE = 'Ajoutez l\'e-mail de l\'apprenti sur sa fiche.';

    public const NO_CONTRACT_TUTOR = 'Indiquez le tuteur dans le contrat.';

    public const NO_LEGAL = 'Ce mois ne demande pas la signature du représentant légal.';

    public const NO_EMAIL_LEGAL = 'Ajoutez l\'e-mail du représentant légal dans la candidature.';

    public const APPRENTICE_FIRST = 'L\'apprenti n\'a pas encore signé.';

    public function __construct(private readonly Fiches $fiches) {}

    /**
     * Sends (or sends again: the open link is closed) the link of $signer
     * to the page; $by null when the chain or the automation sends it.
     */
    public function send(FollowUpPage $page, string $signer, ?User $by): FollowUpLink
    {
        if (! in_array($signer, FollowUpLink::SIGNERS, true)) {
            throw new UserFacingHttpException(404, 'Signataire inconnu.');
        }
        if (! in_array($page->part, [FollowUpPage::PLACEMENT, FollowUpPage::COMPANY], true)) {
            throw new UserFacingHttpException(404, 'Page introuvable.');
        }
        $company = $page->part === FollowUpPage::COMPANY;
        if ($signer === FollowUpLink::LEGAL && ! $company) {
            throw new UserFacingHttpException(404, 'Signataire inconnu.');
        }
        $token = Str::random(40);

        $link = DB::transaction(function () use ($page, $signer, $by, $token, $company): FollowUpLink {
            $locked = FollowUpPage::query()->whereKey($page->id)->lockForUpdate()->firstOrFail();
            if ($company ? CompanyPages::signedBy($locked, $signer) : PlacementPages::signedBy($locked, $signer)) {
                throw new UserFacingHttpException(409, $company ? CompanyPages::SIGNED : PlacementPages::SIGNED);
            }
            // The tutor of a placement reads what the trainee wrote first; the apprentice's tutor does not wait.
            if (! $company && $signer === FollowUpLink::TUTOR && ! PlacementPages::signedBy($locked, FollowUpLink::TRAINEE)) {
                throw new UserFacingHttpException(409, self::TRAINEE_FIRST);
            }
            if ($signer === FollowUpLink::LEGAL) {
                return $this->legalLink($locked, $token, $by);
            }
            $personId = $signer === FollowUpLink::TRAINEE ? $locked->person_id : self::tutorOf($locked);
            if ($personId === null) {
                throw new UserFacingHttpException(409, $company ? self::NO_CONTRACT_TUTOR : self::NO_TUTOR);
            }
            $card = $this->fiches->contactCard('person', $personId);
            $email = is_string($card['email'] ?? null) ? trim($card['email']) : '';
            if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                throw new UserFacingHttpException(409, match (true) {
                    $signer === FollowUpLink::TUTOR => self::NO_EMAIL_TUTOR,
                    $company => self::NO_EMAIL_APPRENTICE,
                    default => self::NO_EMAIL_TRAINEE,
                });
            }

            self::close($locked, $signer);

            return FollowUpLink::query()->create([
                'follow_up_page_id' => $locked->id,
                'signer' => $signer,
                'person_id' => $personId,
                'email' => $email,
                'signer_name' => trim(($card['first_name'] ?? '').' '.mb_strtoupper((string) ($card['last_name'] ?? ''))),
                'token_hash' => hash('sha256', $token),
                'expires_at' => CarbonImmutable::now('Europe/Paris')->startOfDay()->addDays(self::VALID_DAYS)->endOfDay(),
                'email_status' => 'pending',
                'created_by' => $by?->id,
            ]);
        });
        SendFollowUpLink::dispatch($link->id, $token)->afterCommit();

        return $link;
    }

    /**
     * The legal representative's link to a company page (under the page's
     * lock): only for a month he signs, after the apprentice, to the address
     * of the candidature.
     */
    private function legalLink(FollowUpPage $locked, string $token, ?User $by): FollowUpLink
    {
        if (! CompanyPages::legalRequired($locked)) {
            throw new UserFacingHttpException(409, self::NO_LEGAL);
        }
        if (! CompanyPages::signedBy($locked, FollowUpLink::TRAINEE)) {
            throw new UserFacingHttpException(409, self::APPRENTICE_FIRST);
        }
        $legal = CompanyPages::legal($locked->dossier_id, $locked->person_id);
        if ($legal['email'] === null) {
            throw new UserFacingHttpException(409, self::NO_EMAIL_LEGAL);
        }
        self::close($locked, FollowUpLink::LEGAL);

        return FollowUpLink::query()->create([
            'follow_up_page_id' => $locked->id,
            'signer' => FollowUpLink::LEGAL,
            'person_id' => $locked->person_id,
            'email' => $legal['email'],
            'signer_name' => $legal['name'],
            'token_hash' => hash('sha256', $token),
            'expires_at' => CarbonImmutable::now('Europe/Paris')->startOfDay()->addDays(self::VALID_DAYS)->endOfDay(),
            'email_status' => 'pending',
            'created_by' => $by?->id,
        ]);
    }

    /**
     * The open link of $token, or null for anything invalid (unknown,
     * expired, closed, page gone, dossier in the trash, trainee anonymised,
     * a tutor who is no longer the placement's or the contract's, a company
     * page whose dossier has no contract for the trainee any more): the
     * public page answers the same 404.
     */
    public static function find(string $token): ?FollowUpLink
    {
        if (preg_match('/^[A-Za-z0-9]{40}$/', $token) !== 1) {
            return null;
        }
        $link = FollowUpLink::query()->where('token_hash', hash('sha256', $token))->first();

        return $link !== null && self::usable($link) ? $link : null;
    }

    /**
     * Whether a link still leads somewhere: open, not expired, its page and
     * dossier there, the trainee not anonymised and, for a tutor, still the
     * placement's tutor, for the legal representative a month he still signs
     * (the public page and the sending job ask the same).
     */
    public static function usable(FollowUpLink $link): bool
    {
        if (! $link->isOpen()) {
            return false;
        }
        $page = FollowUpPage::query()->find($link->follow_up_page_id);
        if ($page === null || ! Dossier::query()->whereKey($page->dossier_id)->exists()
            || app(Fiches::class)->anonymisedIds([$page->person_id]) !== []) {
            return false;
        }

        if ($page->part === FollowUpPage::COMPANY && (Paperwork::alternance($page->dossier_id)['apprentice_person_id'] ?? null) !== $page->person_id) {
            return false;
        }

        if ($link->signer === FollowUpLink::LEGAL) {
            return CompanyPages::legalRequired($page);
        }

        return ! ($link->signer === FollowUpLink::TUTOR && self::tutorOf($page) !== $link->person_id);
    }

    public static function openFor(FollowUpPage $page, string $signer): ?FollowUpLink
    {
        return FollowUpLink::query()->where('follow_up_page_id', $page->id)->where('signer', $signer)
            ->whereNull('closed_at')->where('expires_at', '>', now())->first();
    }

    /** Closes the open link of $signer to the page (sent again, signed, signed on paper). */
    public static function close(FollowUpPage $page, string $signer): void
    {
        FollowUpLink::query()->where('follow_up_page_id', $page->id)->where('signer', $signer)
            ->whereNull('closed_at')->update(['closed_at' => now(), 'code_hash' => null]);
    }

    /** The absolute address of the public page of a link (livret/… for a company page, livret-suivi/… otherwise). */
    public static function url(string $token, string $part = FollowUpPage::PLACEMENT): string
    {
        return TenantUrl::route(self::routePrefix($part).'show', $token);
    }

    /** The name prefix of the public routes of a part's links (booklet.public. is the apprenticeship booklet's, kept). */
    public static function routePrefix(string $part): string
    {
        return $part === FollowUpPage::COMPANY ? 'booklet.public.' : 'follow-up-booklet.public.';
    }

    /**
     * The tutor of a page: of the placement (the trainee's host row) or of
     * the alternance contract (company page); null when none.
     */
    public static function tutorOf(FollowUpPage $page): ?string
    {
        if ($page->part === FollowUpPage::COMPANY) {
            $tutor = Paperwork::alternance($page->dossier_id)['tutor_person_id'] ?? null;

            return is_string($tutor) ? $tutor : null;
        }

        return PlacementPages::placementOf($page)['host']->tutor_person_id ?? null;
    }
}
