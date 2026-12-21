<?php

use App\Exceptions\UserFacingHttpException;
use App\Modules\Catalogue\Training;
use App\Modules\Core\References\ReferenceItem;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Core\References\ReferenceUsage;
use App\Modules\Core\Tenancy\TenantContext;
use App\Modules\Sessions\Booklets\Templates\BookletKind;
use App\Modules\Sessions\Booklets\Templates\BookletTemplate;
use App\Modules\Sessions\Booklets\Templates\BookletTemplates;
use App\Modules\Sessions\Booklets\Templates\TemplateParts;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;

require_once __DIR__.'/../../Admissions/Support/admissions.php';

beforeEach(function () {
    adSetUp();
    Storage::fake('local');
    $this->templates = app(BookletTemplates::class);
    $this->by = admin(twoFactor: true);
});

/** @param array<string, mixed> $over */
function kindData(BookletKind $kind, array $over = []): array
{
    return ['kind' => $kind->value, 'name' => 'Modèle', 'team' => [], 'training_ids' => [], 'das_ids' => [], 'parts' => TemplateParts::defaults($kind), ...$over];
}

function kindDas(int $n = 0): string
{
    return ReferenceItem::query()->where('list', ReferenceList::Das)->orderBy('position')->orderBy('id')->skip($n)->firstOrFail()->id;
}

/** @return array<string, mixed> */
function kindPart(string $type, string $body, array $signers = []): array
{
    return ['type' => $type, 'title' => 'Partie', 'enabled' => true, 'body' => $body, 'signers' => $signers];
}

it('has one default template per kind; the continuing training one has nothing to sign', function () {
    $centre = $this->templates->default(BookletKind::Centre);

    expect($centre->kind)->toBe(BookletKind::Centre)->and($centre->is_default)->toBeTrue()
        ->and(array_column($centre->parts, 'type'))->toBe(['partners', 'team', 'pathway', 'months', 'grid'])
        ->and(array_merge([], ...array_column($centre->parts, 'signers')))->toBe([])
        ->and($this->templates->default(BookletKind::Alternance)->kind)->toBe(BookletKind::Alternance)
        ->and(BookletTemplate::query()->where('is_default', true)->count())->toBe(2);

    BookletTemplate::query()->delete();
    expect($this->templates->default(BookletKind::Centre)->kind)->toBe(BookletKind::Centre)
        ->and(BookletTemplate::query()->count())->toBe(1);
});

it('asks the kind at the creation and never changes it', function () {
    expect(fn () => $this->templates->save(null, [...kindData(BookletKind::Centre), 'kind' => null], $this->by))->toThrow(ValidationException::class, 'Choisissez');

    $saved = $this->templates->save(null, kindData(BookletKind::Centre), $this->by);
    $this->templates->save($saved, [...kindData(BookletKind::Centre), 'kind' => 'alternance'], $this->by);

    expect($saved->fresh()->kind)->toBe(BookletKind::Centre);
});

it('refuses the parts, the signers and the fields of the other kind', function (BookletKind $kind, array $part, string $message) {
    expect(fn () => $this->templates->save(null, kindData($kind, ['parts' => [$part]]), $this->by))->toThrow(ValidationException::class, $message);
})->with([
    'part' => [BookletKind::Centre, ['type' => 'visits', 'title' => 'Visites', 'enabled' => true], 'n\'existe pas'],
    'signer' => [BookletKind::Centre, fn () => kindPart('commitment', 'Texte', ['tutor']), 'Signataire inconnu.'],
    'field, centre' => [BookletKind::Centre, fn () => kindPart('text', 'Bonjour {apprenti}, {tuteur}.'), '{apprenti}'],
    'field, alternance' => [BookletKind::Alternance, fn () => kindPart('text', 'Bonjour {stagiaire}.'), '{stagiaire}'],
]);

it('takes the template of the training, then that of its DAS, then the default, for each kind', function () {
    $training = adTraining();
    $other = adTraining('Autre formation');
    $find = fn (BookletKind $kind = BookletKind::Centre) => $this->templates->forTraining($training->id, $kind)->name;
    expect($find())->toBe('Livret de suivi');

    $das = $this->templates->save(null, kindData(BookletKind::Centre, ['name' => 'Du DAS', 'das_ids' => [$training->das_id]]), $this->by);
    expect($find())->toBe('Du DAS')
        // A training created later in the DAS takes it too; the other kind is untouched.
        ->and($this->templates->forTraining($other->id, BookletKind::Centre)->name)->toBe('Du DAS')
        ->and($this->templates->forTraining($training->id, BookletKind::Alternance)->is_default)->toBeTrue();

    $own = $this->templates->save(null, kindData(BookletKind::Centre, ['name' => 'Le sien', 'training_ids' => [$training->id]]), $this->by);
    $this->templates->save(null, kindData(BookletKind::Alternance, ['name' => 'Alternance', 'training_ids' => [$training->id]]), $this->by);
    expect($find())->toBe('Le sien')->and($find(BookletKind::Alternance))->toBe('Alternance');

    $resolved = $this->templates->resolve([$training->id, $other->id], BookletKind::Centre);
    expect($resolved[$training->id]['why'])->toBe('training')->and($resolved[$other->id]['why'])->toBe('das');

    // Archived, a template is ignored; a training moved to another DAS leaves the one of the former.
    $this->templates->archive($own);
    expect($find())->toBe('Du DAS');
    Training::query()->whereKey($training->id)->update(['das_id' => kindDas(1) === $training->das_id ? kindDas(0) : kindDas(1)]);
    expect($find())->toBe('Livret de suivi')
        ->and($this->templates->resolve([$training->id], BookletKind::Centre)[$training->id]['why'])->toBe('default');
    $this->templates->archive($das);
    expect($this->templates->forTraining($other->id, BookletKind::Centre)->is_default)->toBeTrue();
});

it('moves a DAS from one template to the other, within its kind', function () {
    $das = kindDas();
    $first = $this->templates->save(null, kindData(BookletKind::Centre, ['name' => 'Un', 'das_ids' => [$das]]), $this->by);
    $alternance = $this->templates->save(null, kindData(BookletKind::Alternance, ['name' => 'Alt', 'das_ids' => [$das]]), $this->by);
    $this->templates->save(null, kindData(BookletKind::Centre, ['name' => 'Deux', 'das_ids' => [$das]]), $this->by);

    expect($this->templates->dasIds($first))->toBe([])->and($this->templates->dasIds($alternance))->toBe([$das])
        ->and(ReferenceUsage::isInUse(ReferenceItem::query()->findOrFail($das)))->toBeTrue()
        ->and(fn () => $this->templates->save(null, kindData(BookletKind::Centre, ['das_ids' => [(string) Str::uuid7()]]), $this->by))
        ->toThrow(ValidationException::class, 'DAS inconnu.');
});

it('copies to the other kind what exists there, and says what it removed', function () {
    $source = $this->templates->save(null, kindData(BookletKind::Alternance, ['parts' => [
        ...TemplateParts::defaults(BookletKind::Alternance),
        kindPart('commitment', '{apprenti} s\'engage.', ['trainee', 'tutor']),
        kindPart('commitment', 'L\'entreprise s\'engage.', ['employer']),
    ]]), $this->by);

    ['template' => $copy, 'removed' => $removed] = $this->templates->duplicate($source, $this->by, BookletKind::Centre);

    expect($copy->kind)->toBe(BookletKind::Centre)
        ->and(array_column($copy->parts, 'type'))->toBe(['partners', 'team', 'pathway', 'months', 'grid', 'commitment', 'text'])
        ->and($copy->parts[5]['signers'])->toBe(['trainee'])->and($copy->parts[5]['body'])->toBe('{stagiaire} s\'engage.')
        ->and($copy->parts[6]['signers'])->toBe([])
        ->and($copy->parts[3]['title'])->toBe('Suivi mensuel')
        ->and(implode(', ', $removed))->toContain('Suivis en entreprise et accompagnements')->toContain('maître d\'apprentissage');

    ['template' => $same, 'removed' => $none] = $this->templates->duplicate($source, $this->by);
    expect($same->kind)->toBe(BookletKind::Alternance)->and($none)->toBe([]);
});

it('never archives the default template of a kind', function () {
    expect(fn () => $this->templates->archive($this->templates->default(BookletKind::Centre)))->toThrow(UserFacingHttpException::class);
});

it('shows the templates by kind, asks the kind, and names the template a training or a DAS leaves', function () {
    $training = adTraining();
    $first = $this->templates->save(null, kindData(BookletKind::Centre, ['name' => 'Du DAS', 'training_ids' => [$training->id], 'das_ids' => [$training->das_id]]), $this->by);
    $this->actingAs($this->by);

    $this->get('/livrets/modeles')->assertInertia(fn (AssertableInertia $p) => $p->has('kinds', 2)->where('kinds.1.value', 'centre')
        ->where('templates', fn ($rows) => collect($rows)->firstWhere('id', $first->id)['formations'] === [$training->title]
            && count(collect($rows)->firstWhere('id', $first->id)['das']) === 1));
    $this->get('/livrets/modeles/nouveau')->assertInertia(fn (AssertableInertia $p) => $p->component('sessions/booklet-templates/create'));
    $this->get('/livrets/modeles/nouveau?type=centre')->assertInertia(fn (AssertableInertia $p) => $p->component('sessions/booklet-templates/edit')
        ->where('template.kind', 'centre')->has('template.parts', 5)->has('signers', 2)->has('filled_parts', 5)
        ->where('training_options', fn ($o) => collect($o)->firstWhere('id', $training->id)['used_by'] === 'Du DAS')
        // The list of trainings follows the DAS ticked.
        ->where('training_options', fn ($o) => collect($o)->firstWhere('id', $training->id)['das_id'] === $training->das_id)
        ->where('das_options', fn ($o) => collect($o)->firstWhere('id', $training->das_id)['used_by'] === 'Du DAS'));
    // Its own page does not name itself.
    $this->get("/livrets/modeles/{$first->id}")->assertInertia(fn (AssertableInertia $p) => $p->where('template.das_ids', [$training->das_id])
        ->where('das_options', fn ($o) => collect($o)->firstWhere('id', $training->das_id)['used_by'] === null));

    $this->post("/livrets/modeles/{$first->id}/dupliquer", ['kind' => 'alternance'])->assertRedirect();
    expect(BookletTemplate::query()->where('name', 'Copie de Du DAS')->sole()->kind)->toBe(BookletKind::Alternance);
});

it('tells on the training page which template serves, for each kind, and why', function () {
    $training = adTraining();
    $this->templates->save(null, kindData(BookletKind::Centre, ['name' => 'Du DAS', 'das_ids' => [$training->das_id]]), $this->by);

    $this->actingAs($this->by)->get("/catalogue/{$training->id}")->assertInertia(fn (AssertableInertia $p) => $p
        ->where('blocks', function ($blocks) {
            $rows = collect($blocks)->firstWhere('key', 'booklet_templates')['data']['cards'];

            return $rows[0]['why'] === 'Livret par défaut' && $rows[1]['name'] === 'Du DAS' && str_starts_with($rows[1]['why'], 'Choisi pour le DAS ') && $rows[1]['edit_href'] !== null;
        }));
});

it('keeps the former templates as alternance when the kinds arrive', function () {
    // A row written without a kind, as the former ones.
    DB::table('follow_up_templates')->insert(['id' => $id = (string) Str::uuid7(), 'tenant_id' => app(TenantContext::class)->id(), 'name' => 'Ancien', 'team' => '[]', 'logos' => '[]', 'parts' => '[]', 'created_at' => now(), 'updated_at' => now()]);
    expect(DB::table('follow_up_templates')->where('id', $id)->value('kind'))->toBe('alternance')
        ->and(DB::table('follow_up_templates')->where('kind', 'centre')->where('is_default', true)->count())->toBeLessThanOrEqual(1);
});

it('says what each part filled by the application prints, by kind', function () {
    $this->actingAs($this->by);

    $this->get('/livrets/modeles/nouveau?type=alternance')->assertInertia(fn (AssertableInertia $p) => $p
        ->has('filled_descriptions', 7)
        ->where('filled_descriptions.partners', 'L\'apprenti, son représentant légal s\'il en a un, l\'employeur et le maître d\'apprentissage, le centre de formation : repris du contrat.'));
    $this->get('/livrets/modeles/nouveau?type=centre')->assertInertia(fn (AssertableInertia $p) => $p
        ->has('filled_descriptions', 5)
        ->where('filled_descriptions.months', 'Un tableau par mois : les séances suivies, le travail réalisé et l\'observation du formateur, puis les signatures.'));
});
