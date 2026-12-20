<?php

use App\Modules\Catalogue\Training;
use App\Modules\Sessions\Booklets\Templates\BookletKind;
use App\Modules\Sessions\Booklets\Templates\BookletTemplate;
use App\Modules\Sessions\Booklets\Templates\BookletTemplates;
use App\Modules\Sessions\Booklets\Templates\TemplateParts;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;

require_once __DIR__.'/../../Admissions/Support/admissions.php';

beforeEach(function () {
    adSetUp();
    Storage::fake('local');
    $this->templates = app(BookletTemplates::class);
    $this->by = admin(twoFactor: true);
    $this->training = adTraining();
    $this->url = "/livrets/modeles/formations/{$this->training->id}";
});

/** A template of $kind, saved with these links. */
function tbTemplate(BookletKind $kind, string $name, array $links = []): BookletTemplate
{
    return app(BookletTemplates::class)->save(null, ['kind' => $kind->value, 'name' => $name, 'team' => [], 'training_ids' => [], 'das_ids' => [],
        'parts' => TemplateParts::defaults($kind), ...$links], test()->by);
}

/** The two cards of the « Livret » block of the training page. */
function tbCards(): array
{
    $cards = [];
    test()->get('/catalogue/'.test()->training->id)->assertOk()->assertInertia(function (AssertableInertia $p) use (&$cards) {
        $p->where('blocks', function ($blocks) use (&$cards) {
            $block = collect($blocks)->firstWhere('key', 'booklet_templates');
            $cards = ['title' => $block['title'], ...$block['data']];

            return true;
        });
    });

    return $cards;
}

it('shows for each kind which booklet serves the training and why, the switch of the others, and the choices', function () {
    $das = tbTemplate(BookletKind::Centre, 'Hôtellerie', ['das_ids' => [$this->training->das_id]]);
    $other = tbTemplate(BookletKind::Centre, 'Autre');
    tbTemplate(BookletKind::Alternance, 'Alternants');
    $this->actingAs($this->by);

    $data = tbCards();
    [$alternance, $centre] = $data['cards'];
    expect($data['title'])->toBe('Livret')->and($data['can_edit'])->toBeTrue()
        ->and($alternance)->toMatchArray(['kind' => 'alternance', 'name' => "Livret d'apprentissage", 'why' => 'Livret par défaut', 'chosen' => null, 'enabled' => null])
        ->and($centre)->toMatchArray(['kind' => 'centre', 'name' => 'Hôtellerie', 'why' => 'Choisi pour le DAS Hôtellerie-restauration', 'chosen' => null, 'enabled' => false])
        ->and(array_column($centre['options'], 'name'))->toBe(['Autre', 'Hôtellerie'])
        ->and(array_column($alternance['options'], 'name'))->toBe(['Alternants'])
        ->and($centre['preview_href'])->toContain("/livrets/modeles/{$das->id}/apercu.pdf")
        ->and($centre['edit_href'])->toContain("/livrets/modeles/{$das->id}");
    expect($other->id)->not->toBe($das->id);
});

it('chooses a booklet for the training, before that of its DAS, then goes back to it', function () {
    $das = tbTemplate(BookletKind::Centre, 'Hôtellerie', ['das_ids' => [$this->training->das_id]]);
    $own = tbTemplate(BookletKind::Centre, 'Commis');
    $this->actingAs($this->by);

    $this->post("{$this->url}/choisir", ['kind' => 'centre', 'template_id' => $own->id])->assertRedirect()->assertSessionHasNoErrors();
    expect($this->templates->resolve([$this->training->id], BookletKind::Centre)[$this->training->id])->toMatchArray(['why' => 'training'])
        ->and(tbCards()['cards'][1])->toMatchArray(['name' => 'Commis', 'why' => 'Choisi pour cette formation', 'chosen' => $own->id]);

    $this->post("{$this->url}/choisir", ['kind' => 'centre', 'template_id' => null])->assertRedirect();
    expect($this->templates->forTraining($this->training->id, BookletKind::Centre)->id)->toBe($das->id)
        ->and($this->templates->forTraining($this->training->id, BookletKind::Alternance)->is_default)->toBeTrue();
});

it('refuses a booklet of the other kind, archived, the default one or unknown', function (Closure $pick) {
    $this->actingAs($this->by);

    $this->post("{$this->url}/choisir", ['kind' => 'centre', 'template_id' => $pick()])->assertSessionHasErrors('template_id');
    expect($this->templates->resolve([$this->training->id], BookletKind::Centre)[$this->training->id]['why'])->toBe('default');
})->with([
    'other kind' => [fn () => tbTemplate(BookletKind::Alternance, 'Alternants')->id],
    'archived' => [function () {
        $t = tbTemplate(BookletKind::Centre, 'Ancien');
        app(BookletTemplates::class)->archive($t);

        return $t->id;
    }],
    'default' => [fn () => app(BookletTemplates::class)->default(BookletKind::Centre)->id],
    'unknown' => [fn () => '01a2950e-2c0f-7c56-a3e5-5f5818fe9f2f'],
]);

it('personalises: a copy of the booklet that serves, for this training alone, opened in the editor', function () {
    $das = tbTemplate(BookletKind::Centre, 'Hôtellerie', ['das_ids' => [$this->training->das_id]]);
    $sibling = adTraining('Serveur en brasserie');
    $this->actingAs($this->by);

    $response = $this->post("{$this->url}/personnaliser", ['kind' => 'centre']);
    $copy = BookletTemplate::query()->where('name', $this->training->title)->sole();

    $response->assertRedirect("/livrets/modeles/{$copy->id}");
    expect($copy->kind)->toBe(BookletKind::Centre)->and(array_column($copy->parts, 'title'))->toBe(array_column($das->parts, 'title'))
        ->and($this->templates->trainingIds($copy))->toBe([$this->training->id])->and($this->templates->dasIds($copy))->toBe([])
        ->and($this->templates->forTraining($this->training->id, BookletKind::Centre)->id)->toBe($copy->id)
        ->and($this->templates->forTraining($sibling->id, BookletKind::Centre)->id)->toBe($das->id);
});

it('turns the booklet of the trainees out of alternance on and off, as the box of the training', function () {
    $this->actingAs($this->by);

    $this->post("{$this->url}/autres-stagiaires", ['enabled' => true])->assertRedirect();
    expect($this->training->fresh()->follow_up_booklet)->toBeTrue()->and(tbCards()['cards'][1]['enabled'])->toBeTrue();

    $this->post("{$this->url}/autres-stagiaires", ['enabled' => false])->assertRedirect();
    expect($this->training->fresh()->follow_up_booklet)->toBeFalse();
});

it('shows the cards without the actions to whom follows the booklets without setting them', function () {
    $reader = userWithPermissions(['sessions.booklets.manage', 'catalogue.view']);
    $this->actingAs($reader);

    $data = tbCards();
    expect($data['can_edit'])->toBeFalse()->and($data['cards'][1]['options'])->toBe([])->and($data['cards'][1]['edit_href'])->toBeNull()
        ->and($data['cards'][1]['preview_href'])->toBeNull();
    $this->post("{$this->url}/autres-stagiaires", ['enabled' => true])->assertForbidden();
    expect($this->training->fresh()->follow_up_booklet)->toBeFalse();
});

it('answers 404 for a training unknown, inactive or in the trash', function () {
    $this->actingAs($this->by);
    $this->post('/livrets/modeles/formations/01a2950e-2c0f-7c56-a3e5-5f5818fe9f2f/personnaliser', ['kind' => 'centre'])->assertNotFound();

    Training::query()->whereKey($this->training->id)->update(['is_active' => false]);
    $this->post("{$this->url}/autres-stagiaires", ['enabled' => true])->assertNotFound();
    $this->post("{$this->url}/personnaliser", ['kind' => 'centre'])->assertNotFound();
    expect($this->training->fresh()->follow_up_booklet)->toBeFalse();

    Training::query()->whereKey($this->training->id)->first()->delete();
    $this->post("{$this->url}/autres-stagiaires", ['enabled' => true])->assertNotFound();
    $this->post("{$this->url}/choisir", ['kind' => 'centre', 'template_id' => null])->assertNotFound();
});
