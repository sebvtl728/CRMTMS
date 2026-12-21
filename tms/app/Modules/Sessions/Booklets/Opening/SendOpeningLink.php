<?php

namespace App\Modules\Sessions\Booklets\Opening;

use App\Modules\Connectors\Smtp\SmtpHostRefused;
use App\Modules\Core\Tenancy\Tenant;
use App\Modules\Core\Tenancy\TenantContext;
use App\Modules\Sessions\Booklets\FollowUpMail;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Throwable;

/**
 * Sends his link to a signer of the opening (the plain token travels in the
 * encrypted payload only). A link renewed, used or no longer his sends
 * nothing. Three tries, then « failed » with a fixed code.
 */
class SendOpeningLink implements ShouldBeEncrypted, ShouldQueue
{
    use SendsOpeningMail;

    public function __construct(public string $commitmentId, public string $token)
    {
        $this->captureTenant();
    }

    public function handle(): void
    {
        $row = Commitment::query()->find($this->commitmentId);
        if ($row === null || $row->email === null || $row->email_status !== 'pending' || $row->token_hash !== hash('sha256', $this->token)
            || app(OpeningAnswering::class)->signer($row) === null) {
            return;
        }
        $booklet = FollowUpBooklet::query()->findOrFail($row->booklet_id);
        $text = $this->text(OpeningMail::LINK, $row, $booklet, [
            'lien' => OpeningMail::url($this->token),
            'date_limite' => (string) $row->expires_at?->setTimezone('Europe/Paris')->format('d/m/Y'),
        ]);
        if ($this->deliver($row->email, new FollowUpMail($text['subject'], $text['body']), 'Ouverture du '.$booklet->kind->booklet().' envoyée par e-mail.', 'follow_up_commitment:'.$row->id)) {
            $this->mark(['email_status' => 'sent', 'email_error_code' => null, 'sent_at' => now()]);
        }
    }

    public function failed(?Throwable $e): void
    {
        $tenant = Tenant::query()->find($this->tenantId);
        if ($tenant !== null) {
            app(TenantContext::class)->run($tenant, fn () => $this->mark(['email_status' => 'failed', 'email_error_code' => $e instanceof SmtpHostRefused ? 'host_refused' : 'refused']));
        }
    }

    /**
     * Only while this very link is the current one.
     *
     * @param  array<string, mixed>  $values
     */
    private function mark(array $values): void
    {
        Commitment::query()->whereKey($this->commitmentId)->where('token_hash', hash('sha256', $this->token))->where('email_status', 'pending')->toBase()->update($values);
    }
}
