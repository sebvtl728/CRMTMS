<?php

namespace App\Console\Commands;

use App\Modules\Admissions\Booklet\CentreMigration;
use App\Modules\Core\Tenancy\ForEachTenant;
use App\Modules\Core\Tenancy\Tenant;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Run by ops/migrate.sh after the migrations (idempotent): the centre part of
 * the apprenticeship booklets is taken over into the follow-up booklets
 * (spec 2026-11-30 § 6), in every organisme, suspended ones included. An
 * organisme that fails is reported (id and error class, on stderr and in the
 * log) but never stops the update of the others: the command still succeeds
 * and the next update retries it.
 */
class MigrateBookletCentrePages extends Command
{
    protected $signature = 'tms:booklets:migrate';

    protected $description = 'Reprend la partie centre des livrets d\'apprentissage dans les livrets de suivi, pour chaque organisme';

    public function handle(CentreMigration $migration): int
    {
        /** @var array<string, string> $errors filled by the closure: tenant id => error class */
        $errors = [];
        ForEachTenant::run(function (Tenant $tenant) use ($migration, &$errors): void {
            try {
                $done = $migration->run();
            } catch (Throwable $e) {
                $errors[$tenant->id] = $e::class;

                throw $e; // logged by ForEachTenant, which goes on with the next organisme
            }
            $this->info("{$tenant->slug} : {$done['pages']} page(s) centre et {$done['marks']} évaluation(s) centre reprises, {$done['ticked']} formation(s) cochées « Livret de suivi ».");
            foreach ($done['without_dossier'] as $c) {
                $this->warn("{$tenant->slug} : candidature {$c['number']} sans dossier, {$c['pages']} page(s) et {$c['marks']} évaluation(s) centre gardées dans le livret d'apprentissage.");
            }
        }, includeSuspended: true);

        foreach ($errors as $tenantId => $class) {
            Log::warning('Booklet centre take-over failed for an organisme; retried at the next update.', ['tenant_id' => $tenantId, 'error' => $class]);
            $this->getOutput()->getErrorStyle()->writeln("Reprise des livrets en échec pour l'organisme {$tenantId} ({$class}) : elle sera relancée à la prochaine mise à jour.");
        }

        return self::SUCCESS;
    }
}
