<?php

namespace App\Console\Commands;

use App\Modules\Core\Audit\AuditRecorder;
use App\Modules\Core\Tenancy\ForEachTenant;
use App\Modules\Core\Trash\TrashRetention;
use App\Modules\Core\Trash\TrashSources;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Scheduled every night (routes/console.php): what has been in the trash for
 * 12 months leaves it; the leaf types that declare a purge (nothing references
 * them) delete those rows for good. Parent types never do (spec 2026-12-06
 * § 6.5, option 1). A failing source is logged and the others still run.
 */
class TrashPurge extends Command
{
    protected $signature = 'tms:trash:purge';

    protected $description = 'Efface définitivement les éléments sans attache restés plus de 12 mois dans la corbeille, pour chaque organisme';

    public function handle(AuditRecorder $audit): int
    {
        $total = 0;
        ForEachTenant::run(function () use ($audit, &$total): void {
            $cutoff = TrashRetention::notBefore(CarbonImmutable::now());
            foreach (TrashSources::all() as $key => $source) {
                if ($source->purge === null) {
                    continue;
                }
                try {
                    $count = ($source->purge)($cutoff);
                } catch (Throwable $e) {
                    Log::warning('Trash purge failed.', ['source' => $key, 'error' => $e::class]);

                    continue;
                }
                if ($count > 0) {
                    $audit->record('trash.purged', null, [], ['type' => $key, 'count' => $count]);
                    $total += $count;
                }
            }
        }, includeSuspended: true);

        $this->info("Éléments effacés : {$total}.");

        return self::SUCCESS;
    }
}
