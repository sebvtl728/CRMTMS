<?php

namespace App\Console\Commands;

use App\Modules\Marches\Region\InseeCommunes;
use Illuminate\Console\Command;

/**
 * Loads the Région's communes reference (ops/migrate.sh, owner role: the
 * table is read only for the application).
 */
class RegionLoadCommunes extends Command
{
    protected $signature = 'tms:region:load-communes {file? : CSV de la Région (défaut : database/data/insee_communes.csv)} {--database=pgsql_owner}';

    protected $description = 'Charge le référentiel des communes INSEE de la Région (code postal, code INSEE, nom)';

    public function handle(): int
    {
        $file = (string) ($this->argument('file') ?? database_path('data/insee_communes.csv'));
        $count = InseeCommunes::load($file, (string) $this->option('database'));
        $this->info("{$count} communes chargées.");

        return self::SUCCESS;
    }
}
