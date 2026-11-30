<?php

namespace App\Console\Commands;

use App\Modules\Admissions\Booklet\BookletTakeOver;
use App\Modules\Core\Tenancy\ForEachTenant;
use App\Modules\Core\Tenancy\Tenant;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Run by ops/migrate.sh after the migrations (idempotent): the apprenticeship
 * booklets (centre and company parts, links, visits, automatic sends) are
 * taken over into the follow-up booklets (spec 2026-11-30 § 6), in every
 * organisme, suspended ones included. An
 * organisme that fails is reported (id and error class, on stderr and in the
 * log) but never stops the update of the others: the command still succeeds
 * and the next update retries it.
 */
class MigrateBooklets extends Command
{
    protected $signature = 'tms:booklets:migrate';

    protected $description = 'Reprend les livrets d\'apprentissage (parties centre et entreprise, liens, visites) dans les livrets de suivi, pour chaque organisme';

    public function handle(BookletTakeOver $migration): int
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
            $this->info("{$tenant->slug} : {$done['company_pages']} page(s) entreprise et {$done['company_marks']} évaluation(s) entreprise reprises, {$done['links']} lien(s), {$done['visits']} visite(s) et {$done['claims']} envoi(s) automatique(s) repris.");
            foreach ($done['without_dossier'] as $c) {
                $this->warn("{$tenant->slug} : candidature {$c['number']} sans dossier, {$c['pages']} page(s) et {$c['marks']} évaluation(s) centre gardées, "
                    ."{$c['company_pages']} page(s) et {$c['company_marks']} évaluation(s) entreprise, {$c['links']} lien(s) et {$c['visits']} visite(s) gardés dans le livret d'apprentissage.");
            }
            foreach ($done['trashed'] as $c) {
                $this->warn("{$tenant->slug} : candidature {$c['number']} à la corbeille : {$c['pages']} page(s) et {$c['marks']} évaluation(s) centre, "
                    ."{$c['company_pages']} page(s) et {$c['company_marks']} évaluation(s) entreprise, {$c['links']} lien(s) et {$c['visits']} visite(s) non repris (restaurez-la : ils le seront à la prochaine mise à jour).");
            }
        }, includeSuspended: true);

        foreach ($errors as $tenantId => $class) {
            Log::warning('Booklet take-over failed for an organisme; retried at the next update.', ['tenant_id' => $tenantId, 'error' => $class]);
            $this->getOutput()->getErrorStyle()->writeln("Reprise des livrets en échec pour l'organisme {$tenantId} ({$class}) : elle sera relancée à la prochaine mise à jour.");
        }

        return self::SUCCESS;
    }
}
