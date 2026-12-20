<?php

namespace App\Modules\Sessions\Booklets;

use App\Exceptions\UserFacingHttpException;
use App\Modules\Core\Signatures\SignatureDrawing;
use App\Modules\Core\Tenancy\TenantStorage;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * What every follow-up booklet link shares (placement and company pages):
 * the page and the link locked (still open, the signer's part unsigned),
 * the code e-mailed (SigningCode) and the signature (drawing checked first: a refused drawing costs
 * no try; archived under booklet_signatures/<link id>.png), the link closed
 * once signed. What a signature covers is the caller's ($write).
 */
final class LinkSigning
{
    public const CODE_MINUTES = SigningCode::MINUTES;

    public const CODE_TRIES = SigningCode::TRIES;

    public const WAIT = SigningCode::WAIT;

    public const NO_CODE = SigningCode::NO_CODE;

    public const EXPIRED = SigningCode::EXPIRED;

    public const TOO_MANY = SigningCode::TOO_MANY;

    public const WRONG = SigningCode::WRONG;

    public const MAIL_FAILED = SigningCode::MAIL_FAILED;

    public function __construct(private readonly SigningCode $codes) {}

    /**
     * The page then the link locked, the link still open and its signer's
     * part unsigned ($signedBy); 409 $signed otherwise (signed meanwhile,
     * closed, expired). Inside a transaction.
     *
     * @param  Closure(FollowUpPage, string): bool  $signedBy
     * @return array{0: FollowUpLink, 1: FollowUpPage}
     */
    public static function lockOpen(FollowUpLink $link, Closure $signedBy, string $signed): array
    {
        $page = FollowUpPage::query()->whereKey($link->follow_up_page_id)->lockForUpdate()->firstOrFail();
        $locked = FollowUpLink::query()->lockForUpdate()->findOrFail($link->id);
        if (! $locked->isOpen() || $signedBy($page, $locked->signer)) {
            throw new UserFacingHttpException(409, $signed);
        }

        return [$locked, $page];
    }

    /**
     * E-mails a new code (template $template: {code}, {organisme}).
     *
     * @param  Closure(FollowUpLink): array{0: FollowUpLink, 1: FollowUpPage}  $lockOpen
     */
    public function sendCode(FollowUpLink $link, string $template, Closure $lockOpen): void
    {
        $code = DB::transaction(function () use ($link, $lockOpen): string {
            [$locked] = $lockOpen($link);

            return SigningCode::issue($locked);
        });
        $this->codes->mail($template, (string) $link->email, $code);
    }

    /**
     * Checks the drawing, then the code, then lets $write sign (it receives
     * the locked link, the locked page and the archived drawing's path) and
     * closes the link; the locked page is returned.
     *
     * @param  Closure(FollowUpLink): array{0: FollowUpLink, 1: FollowUpPage}  $lockOpen
     * @param  Closure(FollowUpLink, FollowUpPage, string): void  $write
     *
     * @throws ValidationException
     */
    public function sign(FollowUpLink $link, string $code, string $drawing, Closure $lockOpen, Closure $write): FollowUpPage
    {
        $png = SignatureDrawing::decode($drawing);
        $signed = DB::transaction(function () use ($link, $code, $png, $lockOpen, $write): ?FollowUpPage {
            [$locked, $page] = $lockOpen($link);
            if (! SigningCode::accepts($locked, $code)) {
                return null; // the try is counted (committed), then refused below
            }

            $path = TenantStorage::path('booklet_signatures', $locked->id.'.png');
            Storage::disk(TenantStorage::DISK)->put($path, $png);
            try {
                $write($locked, $page, $path);
            } catch (\Throwable $e) {
                // Refused (the month changed): no row would name this drawing.
                Storage::disk(TenantStorage::DISK)->delete($path);

                throw $e;
            }
            $locked->forceFill(['closed_at' => CarbonImmutable::now(), 'code_hash' => null])->save();

            return $page;
        });
        if ($signed === null) {
            throw ValidationException::withMessages(['code' => self::WRONG]);
        }

        return $signed;
    }

    /** The signer's online signature on the page (the frozen name of the link, the drawing, where from). */
    public static function stamp(FollowUpPage $page, FollowUpLink $link, string $path, string $ip, string $agent): void
    {
        $signer = $link->signer;
        $page->forceFill([
            $signer.'_signed_at' => CarbonImmutable::now(),
            $signer.'_signature_path' => $path,
            $signer.'_signer_name' => $link->signer_name,
            $signer.'_ip' => mb_substr($ip, 0, 45),
            $signer.'_agent' => mb_substr($agent, 0, 500),
            $signer.'_link_id' => $link->id,
        ])->save();
    }
}
