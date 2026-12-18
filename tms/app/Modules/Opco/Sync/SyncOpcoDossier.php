<?php

namespace App\Modules\Opco\Sync;

use App\Modules\Connectors\Core\ConnectorConfig;
use App\Modules\Connectors\Opco\OpcoFailed;
use App\Modules\Connectors\Opco\OpcoRetryLater;
use App\Modules\Core\Tenancy\SetTenantForJob;
use App\Modules\Core\Tenancy\TenantAwareJob;
use App\Modules\Opco\Models\OpcoDossier;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;

/** « Actualiser » one OPCO dossier now (button of the dossier block). */
class SyncOpcoDossier implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, TenantAwareJob;

    public int $tries = 5;

    public function __construct(public string $opcoDossierId)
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
        return [new SetTenantForJob];
    }

    public function handle(OpcoSync $sync): void
    {
        $d = OpcoDossier::query()->find($this->opcoDossierId);
        $c = $d === null ? null : ConnectorConfig::query()->where('enabled', true)->find($d->connector_config_id);
        if ($d === null || $c === null) {
            return;
        }
        try {
            $sync->refresh($c, $d);
        } catch (OpcoRetryLater $e) {
            $this->release($e->retryAfter ?? $this->backoff()[min($this->attempts(), 4) - 1]);
        } catch (OpcoFailed $e) {
            $d->update(['last_error' => $e->getMessage()]);
            $this->fail($e);
        }
    }
}
