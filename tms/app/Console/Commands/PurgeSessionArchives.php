<?php

namespace App\Console\Commands;

use App\Modules\Core\Tenancy\ForEachTenant;
use App\Modules\Sessions\Archive\SessionArchives;
use Illuminate\Console\Command;

/** Scheduled daily (routes/console.php): the archives of sessions kept their seven days are deleted, in every organisme. */
class PurgeSessionArchives extends Command
{
    protected $signature = 'tms:sessions:purge-archives';

    protected $description = 'Efface les archives de session expirées, pour chaque organisme';

    public function handle(): int
    {
        $total = 0;
        $failed = ForEachTenant::run(function () use (&$total): void {
            $total += SessionArchives::purge();
        });
        $this->info("Archives de session effacées : {$total}.");

        return $failed === [] ? self::SUCCESS : self::FAILURE;
    }
}
