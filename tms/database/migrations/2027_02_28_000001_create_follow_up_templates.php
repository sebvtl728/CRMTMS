<?php

use App\Modules\Core\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * The templates of the apprenticeship booklet (spec 2026-12-20 § 5): one per
 * training at most, the default one for the others. The default template of
 * each organisme takes over the former settings (tenants.settings
 * admissions.booklet: team, director's note, annexes, whose files stay where
 * they are), in the order the booklet was printed in.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('follow_up_templates', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->index()->constrained('tenants')->cascadeOnDelete();
            $table->string('name', 150);
            $table->string('cover_title', 150)->nullable();
            $table->text('director_note')->nullable();
            $table->jsonb('team');
            $table->jsonb('logos');
            $table->jsonb('parts');
            $table->boolean('is_default')->default(false);
            $table->timestampTz('archived_at')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
        });
        DB::statement('create unique index follow_up_templates_default_unique on follow_up_templates (tenant_id) where is_default');
        Rls::enable('follow_up_templates');

        Schema::create('follow_up_template_trainings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->index()->constrained('tenants')->cascadeOnDelete();
            $table->foreignUuid('template_id')->constrained('follow_up_templates')->cascadeOnDelete();
            $table->foreignUuid('training_id')->constrained('trainings')->cascadeOnDelete();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'training_id']);
            $table->index('template_id');
        });
        Rls::enable('follow_up_template_trainings');

        $previous = DB::selectOne("select current_setting('app.tenant_id', true) as v")->v ?? '';
        foreach (DB::table('tenants')->get(['id', 'settings']) as $tenant) {
            DB::statement("select set_config('app.tenant_id', ?, true)", [$tenant->id]);
            DB::table('follow_up_templates')->insert(['id' => (string) Str::uuid7(), 'tenant_id' => $tenant->id,
                ...$this->defaultRow(json_decode((string) ($tenant->settings ?? '[]'), true) ?: []), 'created_at' => now(), 'updated_at' => now()]);
        }
        DB::statement("select set_config('app.tenant_id', ?, true)", [$previous]);
    }

    public function down(): void
    {
        Schema::dropIfExists('follow_up_template_trainings');
        Schema::dropIfExists('follow_up_templates');
    }

    /**
     * @param  array<string, mixed>  $settings  tenants.settings
     * @return array<string, mixed>
     */
    public function defaultRow(array $settings): array
    {
        $booklet = data_get($settings, 'admissions.booklet');
        $booklet = is_array($booklet) ? $booklet : [];
        $part = fn (string $type, string $title, array $more = []) => ['id' => (string) Str::uuid7(), 'type' => $type, 'title' => $title, 'enabled' => true, ...$more];
        $annexes = array_map(
            fn (array $a) => $part('pdf', (string) ($a['title'] ?? 'Annexe'), ['file' => $a['id'], 'size' => (int) ($a['size'] ?? 0), 'sha256' => null, 'signers' => []]),
            array_values(array_filter(is_array($booklet['annexes'] ?? null) ? $booklet['annexes'] : [], fn ($a) => is_array($a) && is_string($a['id'] ?? null))),
        );

        return [
            'name' => 'Livret d\'apprentissage', 'cover_title' => null,
            'director_note' => is_string($booklet['director_note'] ?? null) ? $booklet['director_note'] : null,
            'team' => json_encode(array_values(array_filter(is_array($booklet['team'] ?? null) ? $booklet['team'] : [], 'is_array'))),
            'logos' => '[]',
            'parts' => json_encode([
                $part('partners', 'Présentation des partenaires de la formation'),
                $part('team', 'Équipe pédagogique'),
                $part('pathway', 'Proposition de parcours individualisé de formation'),
                $part('planning', 'Planning prévisionnel d\'alternance'),
                ...$annexes,
                $part('months', 'Suivi de l\'alternance'),
                $part('grid', 'Grilles d\'évaluation'),
                $part('visits', 'Suivis en entreprise et accompagnements'),
            ]),
            'is_default' => true,
        ];
    }
};
