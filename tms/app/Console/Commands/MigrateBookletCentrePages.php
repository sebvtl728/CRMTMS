<?php

namespace App\Console\Commands;

use App\Modules\Admissions\Booklet\CentreMigration;
use App\Modules\Core\Tenancy\ForEachTenant;
use App\Modules\Core\Tenancy\Tenant;
use Illuminate\Console\Command;

/**
 * Run by ops/migrate.sh after the migrations (idempotent): the centre part of
 * the apprenticeship booklets is taken over into the follow-up booklets
 * (spec 2026-11-30 § 6), in every organisme, suspended ones included.
 */
class MigrateBookletCentrePages extends Command
{
    protected $signature = 'tms:booklets:migrate';

    protected $description = 'Reprend la partie centre des livrets d\'apprentissage dans les livrets de suivi, pour chaque organisme';

    public function handle(CentreMigration $migration): int
    {
        $failed = ForEachTenant::run(function (Tenant $tenant) use ($migration): void {
            $done = $migration->run();
            $this->info("{$tenant->slug} : {$done['pages']} page(s) centre et {$done['marks']} évaluation(s) centre reprises, {$done['ticked']} formation(s) cochées « Livret de suivi ».");
            foreach ($done['without_dossier'] as $c) {
                $this->warn("{$tenant->slug} : candidature {$c['number']} sans dossier, {$c['pages']} page(s) et {$c['marks']} évaluation(s) centre gardées dans le livret d'apprentissage.");
            }
        }, includeSuspended: true);

        foreach ($failed as $tenant) {
            $this->error("Échec pour l'organisme {$tenant->slug}");
        }

        return $failed === [] ? self::SUCCESS : self::FAILURE;
    }
}
