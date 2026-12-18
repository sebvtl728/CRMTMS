<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * « DAS pris sur la fiche formateur » on a role: its holders have no followed
 * DAS of their own; their « Ses DAS » are those of their trainer record.
 * The Formateur system role of every organisme starts with it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('roles', function (Blueprint $table): void {
            $table->boolean('das_from_trainer')->default(false);
        });

        $previous = DB::selectOne("select current_setting('app.tenant_id', true) as v")->v ?? '';

        foreach (DB::table('tenants')->pluck('id') as $tenantId) {
            DB::statement("select set_config('app.tenant_id', ?, true)", [$tenantId]);
            $roles = DB::table('roles')->where('tenant_id', $tenantId)->where('name', 'formateur')->pluck('id');
            DB::table('roles')->whereIn('id', $roles)->update(['das_from_trainer' => true]);
            // Their followed DAS meant nothing for them from now on.
            DB::table('user_das')->where('tenant_id', $tenantId)->whereIn('user_id', DB::table('model_has_roles')
                ->whereIn('role_id', $roles)->select('model_id'))->delete();
        }

        DB::statement("select set_config('app.tenant_id', ?, true)", [$previous]);
    }

    public function down(): void
    {
        Schema::table('roles', function (Blueprint $table): void {
            $table->dropColumn('das_from_trainer');
        });
    }
};
