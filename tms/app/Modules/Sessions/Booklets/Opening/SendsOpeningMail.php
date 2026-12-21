<?php

namespace App\Modules\Sessions\Booklets\Opening;

use App\Modules\Connectors\Core\ConnectorRun;
use App\Modules\Connectors\Core\PermanentDeliveryFailure;
use App\Modules\Connectors\Smtp\TenantMailer;
use App\Modules\Core\Mail\MailTemplates;
use App\Modules\Core\Tenancy\TenantAwareJob;
use App\Modules\Core\Tenancy\TenantContext;
use App\Modules\Sessions\Booklets\BookletSubject;
use App\Modules\Sessions\Booklets\FollowUpMail;
use App\Modules\Sessions\Booklets\SendFollowUpLink;
use App\Modules\Sessions\Booklets\Templates\BookletKind;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Jobs\SyncJob;
use RuntimeException;
use Throwable;

/** What the two e-mails of the opening share: the text, the journal of the connector, three tries. */
trait SendsOpeningMail
{
    use Dispatchable, InteractsWithQueue, Queueable, TenantAwareJob;

    public int $tries = 3;

    /** @return list<int> */
    public function backoff(): array
    {
        return [60, 300];
    }

    /**
     * @param  array<string, string>  $extra
     * @return array{subject: string, body: string}
     */
    private function text(string $template, Commitment $row, FollowUpBooklet $booklet, array $extra = []): array
    {
        $data = app(BookletSubject::class)->of($booklet->dossier_id, $booklet->person_id, $booklet->kind)['header'] ?? [];
        $name = (string) ($data['apprentice']['name'] ?? '');

        return app(MailTemplates::class)->render(OpeningMail::key($template, $booklet->kind), [
            'destinataire' => (string) $row->signer_name,
            'role' => mb_strtolower(OpeningParties::label($row->covers, $booklet->kind)),
            ...($booklet->kind === BookletKind::Centre ? ['stagiaire' => $name] : ['apprenti' => $name, 'entreprise' => (string) ($data['employer']['label'] ?? '')]),
            'formation' => (string) ($data['training']['title'] ?? ''),
            'organisme' => (string) (app(TenantContext::class)->current()->name ?? ''),
            ...$extra,
        ]);
    }

    /** True once sent; false when it will not be tried again (failed() was called). Throws to try again. */
    private function deliver(string $email, FollowUpMail $mail, string $done, string $ref): bool
    {
        $error = null;
        $send = function () use ($email, $mail, $done, &$error): string {
            try {
                TenantMailer::for(null)->to($email)->send($mail);
            } catch (Throwable $e) {
                $error = $e;

                throw new RuntimeException(SendFollowUpLink::reason($e));
            }

            return $done;
        };
        $config = TenantMailer::activeConfig(null);
        if ($config !== null) {
            ConnectorRun::track($config, 'out', $send, payloadRef: $ref);
        } else {
            try {
                $send();
            } catch (RuntimeException) {
                // $error is set: handled below.
            }
        }

        /** @var Throwable|null $error */
        if ($error === null) {
            return true;
        }
        if ($this->job instanceof SyncJob || $error instanceof PermanentDeliveryFailure) {
            $this->failed($error);

            return false;
        }

        throw new RuntimeException(SendFollowUpLink::reason($error));
    }
}
