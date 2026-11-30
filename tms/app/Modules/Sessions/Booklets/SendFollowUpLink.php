<?php

namespace App\Modules\Sessions\Booklets;

use App\Modules\Catalogue\Trainings;
use App\Modules\Connectors\Core\ConnectorRun;
use App\Modules\Connectors\Core\PermanentDeliveryFailure;
use App\Modules\Connectors\Smtp\SmtpHostRefused;
use App\Modules\Connectors\Smtp\TenantMailer;
use App\Modules\Core\Mail\MailTemplates;
use App\Modules\Core\Tenancy\Tenant;
use App\Modules\Core\Tenancy\TenantAwareJob;
use App\Modules\Core\Tenancy\TenantContext;
use App\Modules\Crm\Public\Fiches;
use App\Modules\Sessions\Planning\PlanningRows;
use App\Modules\Sessions\Public\Paperwork;
use App\Modules\Sessions\Sessions\TrainingSession;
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
 * Sends the link of a follow-up booklet page to the trainee or the tutor
 * (templates placement_booklet_trainee / placement_booklet_tutor for a
 * placement, booklet_apprentice / booklet_tutor / booklet_legal for a company page; the
 * plain token travels in the encrypted payload only). Reads the current row: a
 * link no longer usable (closed, expired, tutor replaced: FollowUpLinks::usable)
 * sends nothing. Three tries, then « failed » with a
 * fixed code, never the server's text.
 */
class SendFollowUpLink implements ShouldBeEncrypted, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, TenantAwareJob;

    public int $tries = 3;

    public function __construct(public string $linkId, public string $token)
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
        $link = FollowUpLink::query()->find($this->linkId);
        if ($link === null || $link->email_status !== 'pending' || ! FollowUpLinks::usable($link)) {
            return;
        }
        if ($link->email === null) {
            $this->failed(new RuntimeException('no address'));

            return;
        }
        $page = FollowUpPage::query()->findOrFail($link->follow_up_page_id);
        $text = $page->part === FollowUpPage::COMPANY ? $this->companyText($link, $page) : $this->placementText($link, $page);
        if ($text === null) {
            return;
        }
        $done = $page->part === FollowUpPage::COMPANY ? 'Lien du livret d\'apprentissage envoyé par e-mail.' : 'Lien du livret de stage envoyé par e-mail.';

        $error = null;
        $send = function () use ($link, $text, $done, &$error): string {
            try {
                TenantMailer::for(null)->to((string) $link->email)->send(new FollowUpMail($text['subject'], $text['body']));
            } catch (Throwable $e) {
                $error = $e;

                throw new RuntimeException(self::reason($e));
            }

            return $done;
        };
        $config = TenantMailer::activeConfig(null);
        if ($config !== null) {
            ConnectorRun::track($config, 'out', $send, payloadRef: 'follow_up_link:'.$link->id);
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

            throw new RuntimeException(self::reason($error));
        }
        FollowUpLink::query()->whereKey($link->id)->toBase()->update(['email_status' => 'sent', 'email_error_code' => null, 'sent_at' => now()]);
    }

    /**
     * @return array{subject: string, body: string}|null
     */
    private function placementText(FollowUpLink $link, FollowUpPage $page): ?array
    {
        $placement = PlacementPages::placementOf($page);
        if ($placement === null) {
            return null;
        }
        $fiches = app(Fiches::class);
        $recipient = $fiches->contactCard('person', $link->person_id);
        $trainee = $fiches->contactCard('person', $page->person_id);
        $organisationId = $placement['host']?->organisation_id;
        $host = $organisationId === null ? null : $fiches->contactCard('organisation', $organisationId);
        $session = TrainingSession::withTrashed()->find($placement['period']->training_session_id);
        $day = fn (string $date) => CarbonImmutable::createFromFormat('!Y-m-d', $date, 'Europe/Paris')->format('d/m/Y');

        return app(MailTemplates::class)->render($link->signer === FollowUpLink::TUTOR ? FollowUpMail::PLACEMENT_TUTOR : FollowUpMail::PLACEMENT_TRAINEE, [
            'prenom' => (string) ($recipient['first_name'] ?? ''),
            'nom' => (string) ($recipient['last_name'] ?? ''),
            'stagiaire' => (string) ($trainee['label'] ?? ''),
            'stage' => $placement['period']->label,
            'entreprise' => (string) ($host['label'] ?? 'votre entreprise d\'accueil'),
            'du' => $day($placement['from']),
            'au' => $day($placement['to']),
            'formation' => $session === null ? '' : (string) (PlanningRows::sessionLabels([$session])[$session->id] ?? $session->number),
            'lien' => FollowUpLinks::url($this->token),
            'date_limite' => $link->expires_at->setTimezone('Europe/Paris')->format('d/m/Y'),
            'organisme' => (string) (app(TenantContext::class)->current()->name ?? ''),
        ]);
    }

    /**
     * The monthly link of the apprenticeship booklet (templates
     * booklet_apprentice / booklet_tutor, the variables of before the switch).
     *
     * @return array{subject: string, body: string}|null
     */
    private function companyText(FollowUpLink $link, FollowUpPage $page): ?array
    {
        $contract = Paperwork::alternance($page->dossier_id);
        if ($contract === null || $page->month === null) {
            return null;
        }
        $fiches = app(Fiches::class);
        // The legal representative is not a person of the CRM: his name comes from the candidature.
        $legal = $link->signer === FollowUpLink::LEGAL ? CompanyPages::legal($page->dossier_id, $page->person_id) : null;
        $recipient = $legal ?? $fiches->contactCard('person', $link->person_id);
        $apprentice = $fiches->contactCard('person', $page->person_id);
        $employerId = $contract['employer_organisation_id'] ?? null;
        $trainingId = $contract['training_id'] ?? null;
        $template = match ($link->signer) {
            FollowUpLink::TUTOR => FollowUpMail::COMPANY_TUTOR,
            FollowUpLink::LEGAL => FollowUpMail::COMPANY_LEGAL,
            default => FollowUpMail::COMPANY_TRAINEE,
        };

        return app(MailTemplates::class)->render($template, [
            'prenom' => (string) ($recipient['first_name'] ?? ''),
            'nom' => (string) ($recipient['last_name'] ?? ''),
            'mois' => mb_strtolower(CentrePages::label($page->month)),
            'apprenti' => (string) ($apprentice['label'] ?? ''),
            'entreprise' => is_string($employerId) ? (string) ($fiches->contactCard('organisation', $employerId)['label'] ?? '') : '',
            'formation' => is_string($trainingId) ? (string) app(Trainings::class)->find($trainingId)?->title : '',
            'lien' => FollowUpLinks::url($this->token, FollowUpPage::COMPANY),
            'date_limite' => $link->expires_at->setTimezone('Europe/Paris')->format('d/m/Y'),
            'organisme' => (string) (app(TenantContext::class)->current()->name ?? ''),
        ]);
    }

    public function failed(?Throwable $e): void
    {
        $tenant = Tenant::query()->find($this->tenantId);
        if ($tenant === null) {
            return;
        }
        app(TenantContext::class)->run($tenant, fn () => FollowUpLink::query()->whereKey($this->linkId)->where('email_status', 'pending')->toBase()
            ->update(['email_status' => 'failed', 'email_error_code' => $e instanceof SmtpHostRefused ? 'host_refused' : 'refused']));
    }

    /** A fixed French reason, never the server's text. */
    public static function reason(Throwable $e): string
    {
        return $e instanceof SmtpHostRefused
            ? 'L\'adresse du serveur d\'envoi est refusée (adresse interne).'
            : 'Le serveur d\'envoi est injoignable ou a refusé le message.';
    }
}
