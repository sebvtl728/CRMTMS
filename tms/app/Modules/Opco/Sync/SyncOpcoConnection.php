<?php

namespace App\Modules\Opco\Sync;

use App\Modules\Connectors\Core\ConnectorConfig;
use App\Modules\Connectors\Core\ConnectorRun;
use App\Modules\Connectors\Opco\OpcoFailed;
use App\Modules\Connectors\Opco\OpcoRetryLater;
use App\Modules\Core\Tenancy\SetTenantForJob;
use App\Modules\Core\Tenancy\TenantAwareJob;
use App\Modules\Opco\OpcoConfigs;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * The synchronisation of one OPCO configuration, journalled as a run of the
 * connector. An unavailable OPCO (429, 5xx, network) releases the job; a
 * configuration error is recorded on the connection and fails it at once.
 */
class SyncOpcoConnection implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, TenantAwareJob;

    public int $tries = 5;

    public int $uniqueFor = 3600;

    /** The error of the OPCO the run ended on (journalled by the run, acted on after it). */
    private OpcoFailed|OpcoRetryLater|null $error = null;

    public function __construct(public string $connectorConfigId)
    {
        $this->captureTenant();
    }

    /** @return list<int> */
    public function backoff(): array
    {
        return [60, 300, 900, 3600];
    }

    public function uniqueId(): string
    {
        return "opco-sync:{$this->connectorConfigId}";
    }

    /** @return list<object> */
    public function middleware(): array
    {
        return [new SetTenantForJob];
    }

    public function handle(OpcoSync $sync): void
    {
        $c = ConnectorConfig::query()->where('enabled', true)->find($this->connectorConfigId);
        if ($c === null) {
            return;
        }
        ConnectorRun::track($c, 'in', function () use ($sync, $c): string {
            try {
                return $sync->run($c);
            } catch (OpcoFailed|OpcoRetryLater $e) {
                $this->error = $e;
                throw $e;
            }
        });
        $error = $this->error;
        if ($error instanceof OpcoRetryLater) {
            $this->release($error->retryAfter ?? $this->backoff()[min($this->attempts(), 4) - 1]);
        } elseif ($error instanceof OpcoFailed) {
            OpcoConfigs::connection($c)->update(['last_error' => $error->getMessage(), 'last_error_at' => now()]);
            $this->fail($error);
        }
    }
}
