<?php

namespace App\Console\Commands;

use App\Modules\Api\Calls\ApiCall;
use App\Modules\Core\Tenancy\ForEachTenant;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/**
 * Scheduled daily at 04:20 Paris time (routes/console.php): the external
 * API call log is kept 12 months, in every organisme (one failing does not
 * stop the others).
 */
class PurgeApiCalls extends Command
{
    public const MONTHS = 12;

    protected $signature = 'tms:api:purge-calls';

    protected $description = 'Efface les appels de l\'API de plus de 12 mois, pour chaque organisme';

    public function handle(): int
    {
        $total = 0;
        $failed = ForEachTenant::run(function () use (&$total): void {
            $total += ApiCall::query()->where('created_at', '<', CarbonImmutable::now('Europe/Paris')->subMonths(self::MONTHS))->delete();
        });

        $this->info("Appels de l'API effacés : {$total}.");

        return $failed === [] ? self::SUCCESS : self::FAILURE;
    }
}
