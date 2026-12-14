<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Marchés M6b: the Région's communes reference (postal code, INSEE code,
 * name). Public national data, the same for every organisme: outside the
 * tenancy (config tms.tenancy.unscoped_tables), read only for the runtime
 * role, loaded by tms:region:load-communes (ops/migrate.sh).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('insee_communes', function (Blueprint $table) {
            $table->char('postal_code', 5);
            $table->char('insee_code', 5);
            $table->string('name', 100);
            $table->primary(['postal_code', 'insee_code', 'name']);
            $table->index('insee_code');
        });

        $runtime = (string) config('database.connections.pgsql.username');
        if ($runtime !== '' && $runtime !== DB::connection()->getConfig('username')) {
            $role = DB::connection()->getQueryGrammar()->wrap($runtime);
            DB::statement("revoke insert, update, delete, truncate on insee_communes from {$role}");
            DB::statement("grant select on insee_communes to {$role}");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('insee_communes');
    }
};
