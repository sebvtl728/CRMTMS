<?php

use App\Modules\Core\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Booklet templates for every trainee (spec 2026-12-20 « modèles pour
 * tous » § 9): a kind (alternance, or continuing training at the centre),
 * one default template per kind, templates linked to a DAS too. Everything
 * existing is alternance.
 */
return new class extends Migration
{
    private const KINDS = "('alternance', 'centre')";

    public function up(): void
    {
        foreach (['follow_up_templates', 'follow_up_template_trainings', 'follow_up_booklets'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->string('kind', 10)->default('alternance'));
            DB::statement("alter table {$name} add constraint {$name}_kind_check check (kind in ".self::KINDS.')');
        }
        DB::statement('drop index follow_up_templates_default_unique');
        DB::statement('create unique index follow_up_templates_default_unique on follow_up_templates (tenant_id, kind) where is_default');
        Schema::table('follow_up_template_trainings', function (Blueprint $table) {
            $table->dropUnique(['tenant_id', 'training_id']);
            $table->unique(['tenant_id', 'training_id', 'kind']);
        });

        Schema::create('follow_up_template_das', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->index()->constrained('tenants')->cascadeOnDelete();
            $table->foreignUuid('template_id')->constrained('follow_up_templates')->cascadeOnDelete();
            $table->foreignUuid('das_id')->constrained('reference_items');
            $table->string('kind', 10);
            $table->timestampsTz();
            $table->unique(['tenant_id', 'das_id', 'kind']);
            $table->index('template_id');
            $table->index('das_id');
        });
        DB::statement('alter table follow_up_template_das add constraint follow_up_template_das_kind_check check (kind in '.self::KINDS.')');
        Rls::enable('follow_up_template_das');

        $previous = DB::selectOne("select current_setting('app.tenant_id', true) as v")->v ?? '';
        foreach (DB::table('tenants')->pluck('id') as $tenantId) {
            DB::statement("select set_config('app.tenant_id', ?, true)", [$tenantId]);
            DB::table('follow_up_templates')->insert(['id' => (string) Str::uuid7(), 'tenant_id' => $tenantId, ...$this->centreRow(), 'created_at' => now(), 'updated_at' => now()]);
        }
        DB::statement("select set_config('app.tenant_id', ?, true)", [$previous]);
    }

    public function down(): void
    {
        Schema::dropIfExists('follow_up_template_das');
        $previous = DB::selectOne("select current_setting('app.tenant_id', true) as v")->v ?? '';
        foreach (DB::table('tenants')->pluck('id') as $tenantId) {
            DB::statement("select set_config('app.tenant_id', ?, true)", [$tenantId]);
            // Their openings lose the link only; the links to the trainings go with them.
            DB::table('follow_up_templates')->where('kind', 'centre')->delete();
        }
        DB::statement("select set_config('app.tenant_id', ?, true)", [$previous]);
        Schema::table('follow_up_template_trainings', function (Blueprint $table) {
            $table->dropUnique(['tenant_id', 'training_id', 'kind']);
            $table->unique(['tenant_id', 'training_id']);
        });
        DB::statement('drop index follow_up_templates_default_unique');
        foreach (['follow_up_templates', 'follow_up_template_trainings', 'follow_up_booklets'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropColumn('kind'));
        }
        DB::statement('create unique index follow_up_templates_default_unique on follow_up_templates (tenant_id) where is_default');
    }

    /**
     * The default template of the continuing training: nothing to sign.
     *
     * @return array<string, mixed>
     */
    public function centreRow(): array
    {
        $part = fn (string $type, string $title) => ['id' => (string) Str::uuid7(), 'type' => $type, 'title' => $title, 'enabled' => true];

        return ['kind' => 'centre', 'name' => 'Livret de suivi', 'team' => '[]', 'logos' => '[]', 'is_default' => true,
            'parts' => json_encode([$part('team', 'Équipe pédagogique'), $part('months', 'Suivi mensuel'), $part('grid', 'Grille de compétences')])];
    }
};
