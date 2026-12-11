<?php

namespace App\Console\Commands;

use App\Modules\Core\Tenancy\ForEachTenant;
use App\Modules\Marches\Tenders\TenderDeadlines;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/**
 * Scheduled every morning at 07:00 Paris time (routes/console.php): in each
 * organisme, the e-mails 7 and 2 days before the deadline of an appel
 * d'offres. One organisme failing does not stop the others.
 */
class MarchesTenderDeadlines extends Command
{
    protected $signature = 'tms:marches:tender-deadlines';

    protected $description = 'Prévient les responsables des appels d\'offres dont la date limite approche';

    public function handle(): int
    {
        $total = 0;
        $now = CarbonImmutable::now('Europe/Paris');
        $failed = ForEachTenant::run(function () use (&$total, $now): void {
            $total += app(TenderDeadlines::class)->run($now);
        });

        $this->info("E-mails de date limite mis en file : {$total}.");

        return $failed === [] ? self::SUCCESS : self::FAILURE;
    }
}
