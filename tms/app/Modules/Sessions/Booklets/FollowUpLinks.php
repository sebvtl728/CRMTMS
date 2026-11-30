<?php

namespace App\Modules\Sessions\Booklets;

use App\Exceptions\UserFacingHttpException;
use App\Modules\Core\Tenancy\TenantUrl;
use App\Modules\Core\Users\User;
use App\Modules\Crm\Public\Fiches;
use App\Modules\Sessions\Dossiers\Dossier;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The personal links of the follow-up booklet: one per page and signer
 * (trainee or tutor) open at a time, 40 random characters of which only the
 * SHA-256 is kept, valid 30 days of Paris; the recipient is the e-mail of
 * the person's fiche at the sending, frozen on the link. Placement pages
 * only for now (the trainee, then the tutor of the period once the trainee
 * signed); step 3 brings the company pages here.
 */
final class FollowUpLinks
{
    public const VALID_DAYS = 30;

    /** The public pages of the links (livret/{token} is the apprenticeship booklet's). */
    public const PUBLIC_PATH = 'livret-suivi';

    public const NO_EMAIL_TRAINEE = 'Ajoutez l\'e-mail du stagiaire sur sa fiche.';

    public const NO_EMAIL_TUTOR = 'Ajoutez l\'e-mail du tuteur sur sa fiche.';

    public const NO_TUTOR = 'Indiquez le tuteur du stage.';

    public const TRAINEE_FIRST = 'Le stagiaire n\'a pas encore signé.';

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
        if ($page->part !== FollowUpPage::PLACEMENT) {
            throw new UserFacingHttpException(404, 'Page introuvable.');
        }
        $token = Str::random(40);

        $link = DB::transaction(function () use ($page, $signer, $by, $token): FollowUpLink {
            $locked = FollowUpPage::query()->whereKey($page->id)->lockForUpdate()->firstOrFail();
            if (PlacementPages::signedBy($locked, $signer)) {
                throw new UserFacingHttpException(409, PlacementPages::SIGNED);
            }
            if ($signer === FollowUpLink::TUTOR && ! PlacementPages::signedBy($locked, FollowUpLink::TRAINEE)) {
                throw new UserFacingHttpException(409, self::TRAINEE_FIRST);
            }
            $personId = $signer === FollowUpLink::TRAINEE ? $locked->person_id : self::tutorOf($locked);
            if ($personId === null) {
                throw new UserFacingHttpException(409, self::NO_TUTOR);
            }
            $card = $this->fiches->contactCard('person', $personId);
            $email = is_string($card['email'] ?? null) ? trim($card['email']) : '';
            if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                throw new UserFacingHttpException(409, $signer === FollowUpLink::TRAINEE ? self::NO_EMAIL_TRAINEE : self::NO_EMAIL_TUTOR);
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
     * The open link of $token, or null for anything invalid (unknown,
     * expired, closed, page gone, dossier in the trash, trainee anonymised,
     * a tutor who is no longer the placement's): the public page answers the
     * same 404.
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
     * placement's tutor (the public page and the sending job ask the same).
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

        return ! ($link->signer === FollowUpLink::TUTOR && $page->part === FollowUpPage::PLACEMENT && self::tutorOf($page) !== $link->person_id);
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

    /** The absolute address of the public page of a link. */
    public static function url(string $token): string
    {
        return TenantUrl::route('follow-up-booklet.public.show', $token);
    }

    /** The tutor of the placement of a page (the trainee's host row), null when none. */
    public static function tutorOf(FollowUpPage $page): ?string
    {
        return PlacementPages::placementOf($page)['host']->tutor_person_id ?? null;
    }
}
