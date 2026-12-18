<?php

namespace App\Modules\Opco\Transmission;

use App\Modules\Connectors\Core\ConnectorConfig;
use App\Modules\Connectors\Core\ConnectorRun;
use App\Modules\Connectors\Opco\OpcoClient;
use App\Modules\Connectors\Opco\OpcoFailed;
use App\Modules\Connectors\Opco\OpcoRetryLater;
use App\Modules\Core\Tenancy\SetTenantForJob;
use App\Modules\Core\Tenancy\TenantAwareJob;
use App\Modules\Finance\Public\InstalmentInvoices;
use App\Modules\Opco\Models\OpcoDossier;
use App\Modules\Opco\Models\OpcoInvoiceTransmission;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Throwable;

/**
 * Sends one validated instalment invoice to the OPCO with its archived PDF
 * (checked against its fingerprint, never rendered again). Retried only
 * while the OPCO is unavailable; a refusal leaves it « failed » for a retry.
 */
class TransmitOpcoInvoice implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, TenantAwareJob;

    public const UNCERTAIN = 'L\'OPCO n\'a pas répondu à l\'envoi : vérifiez sur son portail que la facture n\'a pas été reçue avant de la transmettre à nouveau.';

    public const GAVE_UP = 'Transmission à l\'OPCO impossible.';

    public const ALTERED = 'Le PDF archivé de la facture est introuvable ou altéré : rien n\'a été transmis.';

    public int $tries = 5;

    /** What the run ended on (journalled by the run, acted on after it). */
    private ?string $number = null;

    private ?Throwable $error = null;

    public function __construct(public string $transmissionId)
    {
        $this->captureTenant();
    }

    /** @return list<int> */
    public function backoff(): array
    {
        return [60, 300, 900, 3600];
    }

    /** @return list<object> */
    public function middleware(): array
    {
        return [new SetTenantForJob, (new WithoutOverlapping("tenant:{$this->tenantId}:opco:transmission:{$this->transmissionId}"))->releaseAfter(30)];
    }

    public function handle(OpcoClient $client, InstalmentInvoices $invoices): void
    {
        $t = OpcoInvoiceTransmission::query()->find($this->transmissionId);
        if ($t === null || ! in_array($t->status, [OpcoInvoiceTransmission::PENDING, OpcoInvoiceTransmission::FAILED], true)) {
            return;
        }
        $configId = OpcoDossier::query()->whereKey($t->opco_dossier_id)->value('connector_config_id');
        $c = is_string($configId) ? ConnectorConfig::query()->where('enabled', true)->find($configId) : null;
        if ($c === null) {
            $t->update(['status' => OpcoInvoiceTransmission::FAILED, 'error' => 'Connecteur OPCO désactivé : rien n\'a été transmis.']);

            return;
        }
        $archive = $invoices->archive($t->invoice_id);
        if ($archive === null) {
            $t->update(['status' => OpcoInvoiceTransmission::FAILED, 'error' => self::ALTERED]);

            return;
        }
        $run = ConnectorRun::track($c, 'out', function () use ($client, $c, $t, $archive): string {
            try {
                $this->number = $client->sendInvoice($c, OpcoTransmissions::payload($t), $archive['bytes'], $archive['file_name']);
            } catch (Throwable $e) {
                $this->error = $e;
                throw $e;
            }

            return "Facture transmise à l'OPCO (n° {$this->number}).";
        }, $t->invoice_id);
        $number = $this->number;
        $error = $this->error;
        if (is_string($number)) {
            $t->update(['status' => OpcoInvoiceTransmission::SENT, 'numero_interne_facture' => $number, 'etat' => 'TRANSMIS', 'error' => null, 'connector_run_id' => $run->id]);

            return;
        }
        if ($error instanceof OpcoRetryLater && $error->uncertain) {
            $t->update(['status' => OpcoInvoiceTransmission::FAILED, 'error' => self::UNCERTAIN, 'connector_run_id' => $run->id]);

            return;
        }
        if ($error instanceof OpcoRetryLater && $this->attempts() < $this->tries) {
            $t->update(['connector_run_id' => $run->id]);
            $this->release($error->retryAfter ?? $this->backoff()[min($this->attempts(), 4) - 1]);

            return;
        }
        $message = $error instanceof OpcoFailed || $error instanceof OpcoRetryLater ? $error->getMessage() : self::GAVE_UP;
        $t->update(['status' => OpcoInvoiceTransmission::FAILED, 'error' => $message, 'connector_run_id' => $run->id]);
    }

    /** The job gave up (an unexpected error, its tries spent): a failure the user can retry, never a silent « in progress ». */
    public function failed(?Throwable $e): void
    {
        OpcoInvoiceTransmission::query()->whereKey($this->transmissionId)->where('status', OpcoInvoiceTransmission::PENDING)
            ->update(['status' => OpcoInvoiceTransmission::FAILED, 'error' => self::GAVE_UP]);
    }
}
