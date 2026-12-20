<?php

namespace App\Modules\Sessions\Booklets;

use App\Exceptions\UserFacingHttpException;
use App\Modules\Connectors\Smtp\TenantMailer;
use App\Modules\Core\Mail\MailTemplates;
use App\Modules\Core\Tenancy\TenantContext;
use App\Modules\Sessions\Booklets\Opening\Commitment;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * The 6-digit code e-mailed before an online signature of a booklet (a page
 * by its link, or the opening): only its HMAC (« id|code ») is kept on the
 * locked row, valid 10 minutes, 5 tries, one a minute.
 */
final class SigningCode
{
    public const MINUTES = 10;

    public const TRIES = 5;

    public const WAIT = 'Patientez une minute avant de demander un nouveau code.';

    public const NO_CODE = 'Demandez d\'abord votre code.';

    public const EXPIRED = 'Ce code a expiré : demandez-en un nouveau.';

    public const TOO_MANY = 'Trop d\'essais : demandez un nouveau code.';

    public const WRONG = 'Code incorrect.';

    public const MAIL_FAILED = 'Le code n\'a pas pu être envoyé : réessayez dans un instant.';

    public function __construct(private readonly MailTemplates $templates) {}

    /** A new code on the locked row; 429 within a minute of the last one. */
    public static function issue(FollowUpLink|Commitment $locked): string
    {
        if ($locked->code_sent_at !== null && $locked->code_sent_at->addMinute()->isFuture()) {
            throw new UserFacingHttpException(429, self::WAIT);
        }
        $code = sprintf('%06d', random_int(0, 999999));
        $locked->forceFill([
            'code_hash' => self::hash($locked, $code),
            'code_expires_at' => CarbonImmutable::now()->addMinutes(self::MINUTES),
            'code_tries' => 0,
            'code_sent_at' => CarbonImmutable::now(),
        ])->save();

        return $code;
    }

    /** E-mails the code (template $template: {code}, {organisme}). */
    public function mail(string $template, string $email, string $code): void
    {
        $text = $this->templates->render($template, [
            'code' => $code,
            'organisme' => (string) (app(TenantContext::class)->current()->name ?? ''),
        ]);
        try {
            TenantMailer::for(null)->to($email)->send(new FollowUpMail($text['subject'], $text['body']));
        } catch (Throwable $e) {
            Log::warning('Follow-up booklet code e-mail failed.', ['error' => $e::class]);

            throw new UserFacingHttpException(503, self::MAIL_FAILED);
        }
    }

    /**
     * Whether $code is the one of the locked row. False on a wrong code: the
     * try is counted, the caller commits, then refuses (WRONG).
     *
     * @throws ValidationException no code asked, too many tries, expired
     */
    public static function accepts(FollowUpLink|Commitment $locked, string $code): bool
    {
        if ($locked->code_hash === null) {
            throw ValidationException::withMessages(['code' => self::NO_CODE]);
        }
        if ($locked->code_tries >= self::TRIES) {
            throw ValidationException::withMessages(['code' => self::TOO_MANY]);
        }
        if ($locked->code_expires_at === null || ! $locked->code_expires_at->isFuture()) {
            throw ValidationException::withMessages(['code' => self::EXPIRED]);
        }
        if (hash_equals($locked->code_hash, self::hash($locked, trim($code)))) {
            return true;
        }
        $locked->forceFill(['code_tries' => $locked->code_tries + 1])->save();

        return false;
    }

    private static function hash(FollowUpLink|Commitment $row, string $code): string
    {
        return hash_hmac('sha256', $row->id.'|'.$code, (string) config('app.key'));
    }
}
