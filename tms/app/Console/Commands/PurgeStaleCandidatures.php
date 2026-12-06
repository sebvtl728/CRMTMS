<?php

namespace App\Console\Commands;

use App\Modules\Admissions\Gdpr\PurgeInfoMeetingEntries;
use App\Modules\Admissions\Gdpr\PurgeStaleCandidatures as Purge;
use App\Modules\Core\Tenancy\ForEachTenant;
use Illuminate\Console\Command;

/**
 * Scheduled daily at 03:50 Paris time (routes/console.php): the rejected and
 * withdrawn candidatures untouched for two years are anonymised, in every
 * organisme (one failing does not stop the others).
 */
class PurgeStaleCandidatures extends Command
{
    protected $signature = 'tms:admissions:purge';

    protected $description = 'Anonymise les candidatures non retenues ou désistées sans modification depuis 2 ans et efface les fiches d\'info collective non validées 3 mois après la réunion, pour chaque organisme';

    public function handle(): int
    {
        $total = 0;
        $entries = 0;
        $failed = ForEachTenant::run(function () use (&$total, &$entries): void {
            $total += app(Purge::class)->run();
            $entries += app(PurgeInfoMeetingEntries::class)->run();
        });

        $this->info("Candidatures anonymisées : {$total}.");
        $this->info("Fiches d'info collective effacées : {$entries}.");

        return $failed === [] ? self::SUCCESS : self::FAILURE;
    }
}
