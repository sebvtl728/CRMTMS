<?php

namespace App\Modules\Admissions\InfoMeetings;

use App\Modules\Admissions\Positioning\SendPositioningTest;
use App\Modules\Connectors\Core\ConnectorRun;
use App\Modules\Connectors\Core\PermanentDeliveryFailure;
use App\Modules\Connectors\Smtp\TenantMailer;
use App\Modules\Core\Tenancy\Tenant;
use App\Modules\Core\Tenancy\TenantAwareJob;
use App\Modules\Core\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Jobs\SyncJob;
use RuntimeException;
use Throwable;

/**
 * Sends one personal info meeting link. The address and the text (with the
 * link) travel in the encrypted payload only. Three tries, then « failed »
 * with a fixed French reason (SendPositioningTest::reason).
 */
class SendInfoMeetingInvitation implements ShouldBeEncrypted, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, TenantAwareJob;

    public int $tries = 3;

    public function __construct(public string $invitationId, public string $to, public string $subject, public string $text)
    {
        $this->captureTenant();
    }

    /** @return list<int> */
    public function backoff(): array
    {
        return [60, 300];
    }

    public function handle(): void
    {
        $invitation = InfoMeetingInvitation::query()->find($this->invitationId);
        if ($invitation === null || $invitation->email_status !== InfoMeetingInvitation::PENDING) {
            return;
        }
        $error = null;
        $send = function () use (&$error): string {
            try {
                TenantMailer::for(null)->to($this->to)->send(new InfoMeetingInvitationMail($this->subject, $this->text));
            } catch (Throwable $e) {
                $error = $e;
                throw new RuntimeException(SendPositioningTest::reason($e));
            }

            return 'Fiche d\'info collective envoyée par e-mail.';
        };
        $config = TenantMailer::activeConfig(null);
        if ($config !== null) {
            try {
                ConnectorRun::track($config, 'out', $send, payloadRef: 'info_meeting_invitation:'.$invitation->id);
            } catch (RuntimeException) {
                // $error is set: handled below.
            }
        } else {
            try {
                $send();
            } catch (RuntimeException) {
                // $error is set: handled below.
            }
        }
        /** @var Throwable|null $error */
        if ($error !== null) {
            if ($this->job instanceof SyncJob || $error instanceof PermanentDeliveryFailure) {
                $this->failed($error);

                return;
            }
            throw new RuntimeException(SendPositioningTest::reason($error));
        }
        InfoMeetingInvitation::query()->whereKey($invitation->id)->toBase()
            ->update(['email_status' => InfoMeetingInvitation::SENT, 'emailed_at' => CarbonImmutable::now(), 'email_error' => null]);
    }

    public function failed(?Throwable $e): void
    {
        $tenant = Tenant::query()->find($this->tenantId);
        if ($tenant === null) {
            return;
        }
        app(TenantContext::class)->run($tenant, fn () => InfoMeetingInvitation::query()->whereKey($this->invitationId)
            ->where('email_status', InfoMeetingInvitation::PENDING)->toBase()
            ->update(['email_status' => InfoMeetingInvitation::FAILED, 'email_error' => SendPositioningTest::reason($e ?? new RuntimeException)]));
    }
}
