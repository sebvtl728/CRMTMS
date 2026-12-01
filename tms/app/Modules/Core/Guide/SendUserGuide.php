<?php

namespace App\Modules\Core\Guide;

use App\Modules\Connectors\Core\PermanentDeliveryFailure;
use App\Modules\Connectors\Smtp\TenantMailer;
use App\Modules\Core\Mail\MailTemplates;
use App\Modules\Core\Tenancy\TenantAwareJob;
use App\Modules\Core\Tenancy\TenantContext;
use App\Modules\Core\Tenancy\TenantUrl;
use App\Modules\Core\Users\User;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Sends the link to « Ma documentation » to one user. Reads the CURRENT user:
 * absent or deactivated since queuing, nothing is sent. Three tries with a
 * backoff; a failure carries a fixed French reason (SMTP code at most), never
 * the server's text.
 */
class SendUserGuide implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, TenantAwareJob;

    public int $tries = 3;

    public function __construct(public string $userId)
    {
        $this->captureTenant();
    }

    /**
     * @return list<int> seconds before the 2nd and the 3rd (last) try
     */
    public function backoff(): array
    {
        return [60, 300];
    }

    public function handle(MailTemplates $templates, TenantContext $tenants): void
    {
        $user = User::query()->find($this->userId);
        if ($user === null || ! $user->isActive()) {
            return;
        }

        $mail = $templates->render(GuideMailTemplate::KEY, [
            'destinataire' => $user->name,
            'organisme' => (string) $tenants->current()?->name,
            'role' => $user->role()?->label() ?? '-',
            'lien' => TenantUrl::route('guide.show'),
        ]);

        try {
            TenantMailer::for(null)->to($user->email)->send(new UserGuideMail($mail['subject'], $mail['body']));
        } catch (Throwable $e) {
            $reason = self::reason($e);
            Log::warning('Documentation non envoyée', ['user_id' => $user->id, 'reason' => $reason]);
            if ($e instanceof PermanentDeliveryFailure) {
                $this->fail(new RuntimeException($reason));

                return;
            }

            throw new RuntimeException($reason); // retried (backoff), the server's text is dropped
        }
    }

    /** A fixed French reason: the SMTP reply code at most, never the server's text. */
    private static function reason(Throwable $e): string
    {
        $code = (int) $e->getCode();

        return $code >= 400 && $code <= 599
            ? "Le serveur d'envoi a refusé le message (code {$code})."
            : "Le serveur d'envoi est injoignable ou a refusé le message.";
    }
}
