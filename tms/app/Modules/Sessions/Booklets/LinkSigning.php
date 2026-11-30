<?php

namespace App\Modules\Sessions\Booklets;

use App\Exceptions\UserFacingHttpException;
use App\Modules\Connectors\Smtp\TenantMailer;
use App\Modules\Core\Mail\MailTemplates;
use App\Modules\Core\Signatures\SignatureDrawing;
use App\Modules\Core\Tenancy\TenantContext;
use App\Modules\Core\Tenancy\TenantStorage;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * What every follow-up booklet link shares (placement and company pages):
 * the page and the link locked (still open, the signer's part unsigned),
 * the code e-mailed (HMAC of « link id|code », 10 minutes, 5 tries, one a
 * minute) and the signature (drawing checked first: a refused drawing costs
 * no try; archived under booklet_signatures/<link id>.png), the link closed
 * once signed. What a signature covers is the caller's ($write).
 */
final class LinkSigning
{
    public const CODE_MINUTES = 10;

    public const CODE_TRIES = 5;

    public const WAIT = 'Patientez une minute avant de demander un nouveau code.';

    public const NO_CODE = 'Demandez d\'abord votre code.';

    public const EXPIRED = 'Ce code a expiré : demandez-en un nouveau.';

    public const TOO_MANY = 'Trop d\'essais : demandez un nouveau code.';

    public const WRONG = 'Code incorrect.';

    public const MAIL_FAILED = 'Le code n\'a pas pu être envoyé : réessayez dans un instant.';

    public function __construct(private readonly MailTemplates $templates) {}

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
            if ($locked->code_sent_at !== null && $locked->code_sent_at->addMinute()->isFuture()) {
                throw new UserFacingHttpException(429, self::WAIT);
            }
            $code = sprintf('%06d', random_int(0, 999999));
            $locked->forceFill([
                'code_hash' => self::codeHash($locked, $code),
                'code_expires_at' => CarbonImmutable::now()->addMinutes(self::CODE_MINUTES),
                'code_tries' => 0,
                'code_sent_at' => CarbonImmutable::now(),
            ])->save();

            return $code;
        });
        $text = $this->templates->render($template, [
            'code' => $code,
            'organisme' => (string) (app(TenantContext::class)->current()->name ?? ''),
        ]);
        try {
            TenantMailer::for(null)->to((string) $link->email)->send(new FollowUpMail($text['subject'], $text['body']));
        } catch (Throwable $e) {
            Log::warning('Follow-up booklet code e-mail failed.', ['error' => $e::class]);

            throw new UserFacingHttpException(503, self::MAIL_FAILED);
        }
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
            if ($locked->code_hash === null) {
                throw ValidationException::withMessages(['code' => self::NO_CODE]);
            }
            if ($locked->code_tries >= self::CODE_TRIES) {
                throw ValidationException::withMessages(['code' => self::TOO_MANY]);
            }
            if ($locked->code_expires_at === null || ! $locked->code_expires_at->isFuture()) {
                throw ValidationException::withMessages(['code' => self::EXPIRED]);
            }
            if (! hash_equals((string) $locked->code_hash, self::codeHash($locked, trim($code)))) {
                // The try is counted (committed), then refused below.
                $locked->forceFill(['code_tries' => $locked->code_tries + 1])->save();

                return null;
            }

            $path = TenantStorage::path('booklet_signatures', $locked->id.'.png');
            Storage::disk(TenantStorage::DISK)->put($path, $png);
            $write($locked, $page, $path);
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

    private static function codeHash(FollowUpLink $link, string $code): string
    {
        return hash_hmac('sha256', $link->id.'|'.$code, (string) config('app.key'));
    }
}
