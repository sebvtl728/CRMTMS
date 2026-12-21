<?php

use App\Exceptions\UserFacingHttpException;
use App\Modules\Core\Tenancy\Tenant;
use App\Modules\Core\Tenancy\TenantContext;
use App\Modules\Sessions\Booklets\Templates\BookletTemplate;
use App\Modules\Sessions\Booklets\Templates\BookletTemplates;
use App\Modules\Sessions\Booklets\Templates\TemplateParts;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

require_once __DIR__.'/../../Admissions/Support/admissions.php';

beforeEach(function () {
    adSetUp();
    Storage::fake('local');
    $this->templates = app(BookletTemplates::class);
    $this->by = admin(twoFactor: true);
});

/** @param array<string, mixed> $over */
function tplData(array $over = []): array
{
    return ['kind' => 'alternance', 'name' => 'Commis de cuisine', 'cover_title' => 'Livret d’apprentissage', 'director_note' => null, 'team' => [], 'training_ids' => [],
        'parts' => TemplateParts::defaults(), ...$over];
}

function tplPdf(string $name = 'reglement.pdf'): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n%%EOF");
}

it('creates the default template on first read, with the parts of the booklet in today\'s order', function () {
    BookletTemplate::query()->delete();

    $default = $this->templates->default();

    expect($default->is_default)->toBeTrue()
        ->and(array_column($default->parts, 'type'))->toBe(['partners', 'team', 'pathway', 'planning', 'months', 'grid', 'visits'])
        ->and($this->templates->default()->id)->toBe($default->id)
        ->and(BookletTemplate::query()->count())->toBe(1);
});

it('takes over the former settings: team, note and annexes after the planning', function () {
    $annex = (string) Str::uuid7();
    tenant()->forceFill(['settings' => ['admissions' => ['booklet' => [
        'team' => [['role' => 'Responsable', 'name' => 'Anne Petit', 'phone' => null, 'email' => null]],
        'director_note' => 'Bienvenue', 'annexes' => [['id' => $annex, 'title' => 'Règlement intérieur', 'size' => 12]],
    ]]]])->save();
    $row = (require database_path('migrations/2027_02_28_000001_create_follow_up_templates.php'))->defaultRow(tenant()->fresh()->settings);

    $parts = json_decode($row['parts'], true);
    expect(array_column($parts, 'type'))->toBe(['partners', 'team', 'pathway', 'planning', 'pdf', 'months', 'grid', 'visits'])
        ->and($parts[4])->toMatchArray(['title' => 'Règlement intérieur', 'file' => $annex, 'enabled' => true])
        ->and(json_decode($row['team'], true)[0]['name'])->toBe('Anne Petit')
        ->and($row['director_note'])->toBe('Bienvenue');
});

it('gives a training its own template, else the default; linking it elsewhere moves it', function () {
    $training = adTraining();
    expect($this->templates->forTraining($training->id)->is_default)->toBeTrue()
        ->and($this->templates->forTraining(null)->is_default)->toBeTrue();

    $first = $this->templates->save(null, tplData(['training_ids' => [$training->id]]), $this->by);
    expect($this->templates->forTraining($training->id)->id)->toBe($first->id);

    $second = $this->templates->save(null, tplData(['name' => 'Autre', 'training_ids' => [$training->id]]), $this->by);
    expect($this->templates->forTraining($training->id)->id)->toBe($second->id)
        ->and($this->templates->trainingIds($first))->toBe([]);

    $this->templates->archive($second);
    expect($this->templates->forTraining($training->id)->is_default)->toBeTrue();
});

it('refuses a training of another organisme or unknown', function () {
    expect(fn () => $this->templates->save(null, tplData(['training_ids' => [(string) Str::uuid7()]]), $this->by))
        ->toThrow(ValidationException::class, 'Formation inconnue.');
});

it('duplicates the parts and the files, not the trainings', function () {
    $training = adTraining();
    $source = $this->templates->save(null, tplData(['training_ids' => [$training->id], 'director_note' => 'Mot']), $this->by);
    $this->templates->addPdf($source, 'Règlement intérieur', tplPdf());

    ['template' => $copy] = $this->templates->duplicate($source->fresh(), $this->by);

    expect($copy->name)->toBe('Copie de Commis de cuisine')->and($copy->is_default)->toBeFalse()
        ->and($copy->director_note)->toBe('Mot')
        ->and(array_column($copy->parts, 'title'))->toBe(array_column($source->fresh()->parts, 'title'))
        ->and(array_intersect(array_column($copy->parts, 'id'), array_column($source->fresh()->parts, 'id')))->toBe([])
        ->and($this->templates->trainingIds($copy))->toBe([])
        ->and($this->templates->forTraining($training->id)->id)->toBe($source->id);

    // The file is shared: removing it from the copy keeps the source's.
    $pdf = collect($copy->parts)->firstWhere('type', 'pdf');
    $this->templates->save($copy, tplData(['parts' => array_values(array_filter($copy->parts, fn ($p) => $p['type'] !== 'pdf'))]), $this->by);
    expect(Storage::disk('local')->exists(BookletTemplates::filePath($pdf['file'])))->toBeTrue();
    $this->templates->save($source->fresh(), tplData(), $this->by);
    expect(Storage::disk('local')->exists(BookletTemplates::filePath($pdf['file'])))->toBeFalse();
});

it('never archives the default template', function () {
    expect(fn () => $this->templates->archive($this->templates->default()))->toThrow(UserFacingHttpException::class);
});

it('checks the parts', function (array $part, string $message) {
    expect(fn () => $this->templates->save(null, tplData(['parts' => [...TemplateParts::defaults(), ['id' => (string) Str::uuid7(), 'enabled' => true, ...$part]]]), $this->by))
        ->toThrow(ValidationException::class, $message);
})->with([
    'type' => [['type' => 'html', 'title' => 'X'], 'Type de partie inconnu.'],
    'title' => [['type' => 'text', 'title' => ' ', 'body' => 'a'], 'Indiquez le titre.'],
    'text' => [['type' => 'text', 'title' => 'X', 'body' => ''], 'Écrivez le texte.'],
    'commitment without signer' => [['type' => 'commitment', 'title' => 'X', 'body' => 'a', 'signers' => []], 'Choisissez au moins un signataire.'],
    'signer' => [['type' => 'commitment', 'title' => 'X', 'body' => 'a', 'signers' => ['voisin']], 'Signataire inconnu.'],
    'pdf not uploaded' => [['type' => 'pdf', 'title' => 'X', 'file' => '00000000-0000-7000-8000-000000000000'], 'Ajoutez d\'abord le fichier PDF.'],
    'twice the grid' => [['type' => 'grid', 'title' => 'Grille'], 'Cette partie ne figure qu\'une fois.'],
]);

it('keeps the order, the hidden parts and the signers of a save', function () {
    $parts = array_reverse(TemplateParts::defaults());
    $parts[0]['enabled'] = false;
    $parts[] = ['id' => (string) Str::uuid7(), 'type' => 'commitment', 'title' => 'Engagement', 'enabled' => true, 'body' => 'Je m\'engage.', 'signers' => ['tutor', 'trainee']];

    $saved = $this->templates->save(null, tplData(['parts' => $parts]), $this->by)->fresh();

    expect(array_column($saved->parts, 'type'))->toBe(['visits', 'grid', 'months', 'planning', 'pathway', 'team', 'partners', 'commitment'])
        ->and($saved->parts[0]['enabled'])->toBeFalse()
        ->and($saved->parts[7]['signers'])->toBe(['trainee', 'tutor']);
});

it('adds a checked PDF after the planning, and logos', function () {
    $template = $this->templates->save(null, tplData(), $this->by);
    $this->templates->addPdf($template, 'Règlement', tplPdf());
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==');
    $this->templates->addLogo($template->fresh(), UploadedFile::fake()->createWithContent('region.png', $png));
    $template = $template->fresh();

    expect(array_column($template->parts, 'type'))->toBe(['partners', 'team', 'pathway', 'planning', 'pdf', 'months', 'grid', 'visits'])
        ->and($template->parts[4]['sha256'])->toBe(hash('sha256', "%PDF-1.4\n%%EOF"))
        ->and($template->logos)->toHaveCount(1);
    expect(fn () => $this->templates->addPdf($template, 'Faux', UploadedFile::fake()->createWithContent('f.pdf', 'texte')))->toThrow(ValidationException::class, 'Le fichier n\'est pas un PDF.');
    expect(fn () => $this->templates->addLogo($template, tplPdf()))->toThrow(ValidationException::class, 'Choisissez une image PNG ou JPEG.');
});

it('keeps the templates of each organisme apart', function () {
    $this->templates->save(null, tplData(['name' => 'Chez nous']), $this->by);
    $other = Tenant::factory()->create();
    app(TenantContext::class)->run($other, function () {
        expect(BookletTemplate::query()->where('name', 'Chez nous')->exists())->toBeFalse()
            ->and(DB::table('follow_up_templates')->where('name', 'Chez nous')->exists())->toBeFalse();
    });
});
