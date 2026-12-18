<?php

namespace App\Console\Commands;

use App\Modules\Core\Tenancy\ForEachTenant;
use App\Modules\Opco\OpcoConfigs;
use App\Modules\Opco\Sync\SyncOpcoConnection;
use Illuminate\Console\Command;

/**
 * Scheduled every hour from 7:00 to 20:00 Paris time (routes/console.php):
 * in each organisme, one synchronisation job per enabled OPCO configuration.
 */
class OpcoSyncCommand extends Command
{
    protected $signature = 'tms:opco:sync';

    protected $description = 'Synchronise les dossiers des OPCO (API Convergence)';

    public function handle(): int
    {
        $queued = 0;
        $failed = ForEachTenant::run(function () use (&$queued): void {
            foreach (OpcoConfigs::active() as $c) {
                SyncOpcoConnection::dispatch($c->id);
                $queued++;
            }
        });
        $this->info("Synchronisations OPCO lancées : {$queued}.");

        return $failed === [] ? self::SUCCESS : self::FAILURE;
    }
}
