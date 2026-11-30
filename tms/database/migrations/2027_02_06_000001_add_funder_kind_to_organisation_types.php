<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Finance › Financeurs (spec 2026-11-30 § 2.1): the funder types of the
 * organisation_type list tell an OPCO from a public funder by
 * meta.funder_kind (opco | public), never by their code. Run per organisme
 * (FORCE RLS) on the literal codes given by 2027_01_30_000005; a type
 * already carrying a kind is left as it is.
 */
return new class extends Migration
{
    /** @var array<string, string> code => kind */
    private const KINDS = ['opco' => 'opco', 'financeur-public' => 'public'];

    public function up(): void
    {
        $this->eachTenant(function (): void {
            foreach (self::KINDS as $code => $kind) {
                DB::table('reference_items')->where('list', 'organisation_type')->where('code', $code)
                    ->whereRaw("coalesce(meta->>'funder_kind', '') = ''")
                    ->update(['meta' => DB::raw("coalesce(meta, '{}'::jsonb) || jsonb_build_object('funder', true, 'funder_kind', '".$kind."')")]);
            }
        });
    }

    public function down(): void
    {
        $this->eachTenant(fn () => DB::table('reference_items')->where('list', 'organisation_type')
            ->whereRaw("meta ? 'funder_kind'")->update(['meta' => DB::raw("meta - 'funder_kind'")]));
    }

    private function eachTenant(callable $fn): void
    {
        $previous = DB::selectOne("select current_setting('app.tenant_id', true) as v")->v ?? '';
        foreach (DB::table('tenants')->pluck('id') as $tenantId) {
            DB::statement("select set_config('app.tenant_id', ?, true)", [$tenantId]);
            $fn();
        }
        DB::statement("select set_config('app.tenant_id', ?, true)", [$previous]);
    }
};
