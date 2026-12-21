<?php

use App\Modules\Core\Documents\PdfRenderer;
use App\Modules\Sessions\Booklets\Templates\BookletTemplate;
use App\Modules\Sessions\Booklets\Templates\BookletTemplates;
use App\Modules\Sessions\Booklets\Templates\TemplateParts;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;

require_once __DIR__.'/../../Admissions/Support/admissions.php';

beforeEach(function () {
    adSetUp();
    Storage::fake('local');
});

it('creates, edits, duplicates and archives a template from the pages', function () {
    $training = adTraining();
    $this->actingAs(admin(twoFactor: true));
    $this->get('/livrets/modeles')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
        ->component('sessions/booklet-templates/index')->has('templates', 2)->where('templates.0.is_default', true)->where('templates.1.is_default', true));
    $this->get('/livrets/modeles/nouveau')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->component('sessions/booklet-templates/create')->has('kinds', 2));
    $this->get('/livrets/modeles/nouveau?type=alternance')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
        ->component('sessions/booklet-templates/edit')->where('template.id', null)->has('template.parts', 7));

    $data = ['kind' => 'alternance', 'name' => 'Commis', 'team' => [], 'parts' => TemplateParts::defaults(), 'training_ids' => [$training->id]];
    $this->post('/livrets/modeles', $data)->assertSessionHasNoErrors()->assertRedirect();
    $t = BookletTemplate::query()->where('name', 'Commis')->firstOrFail();
    $this->put("/livrets/modeles/{$t->id}", [...$data, 'name' => ''])->assertSessionHasErrors(['name' => 'Indiquez le nom du modèle.']);
    $this->put("/livrets/modeles/{$t->id}", [...$data, 'name' => 'Commis de cuisine'])->assertSessionHasNoErrors();
    $this->post("/livrets/modeles/{$t->id}/documents", ['title' => 'Règlement', 'file' => UploadedFile::fake()->createWithContent('r.pdf', '%PDF-1.4')])->assertSessionHasNoErrors();
    $file = collect($t->fresh()->parts)->firstWhere('type', 'pdf')['file'];
    $this->get("/livrets/modeles/{$t->id}/documents/{$file}")->assertOk()->assertHeader('Content-Type', 'application/pdf');
    // A document is read only through its own template.
    $this->get('/livrets/modeles/'.app(BookletTemplates::class)->default()->id."/documents/{$file}")->assertNotFound();

    $this->get("/livrets/modeles/{$t->id}")->assertInertia(fn (AssertableInertia $p) => $p
        ->where('template.name', 'Commis de cuisine')->where('template.training_ids', [$training->id])->has('template.parts', 8));
    $this->post("/livrets/modeles/{$t->id}/dupliquer")->assertRedirect();
    $this->post("/livrets/modeles/{$t->id}/archiver")->assertRedirect();
    expect($t->fresh()->archived_at)->not->toBeNull()->and(BookletTemplate::query()->count())->toBe(4);
    $this->post("/livrets/modeles/{$t->id}/reprendre")->assertRedirect();
    expect($t->fresh()->archived_at)->toBeNull();
});

it('previews a template with a made-up apprentice', function () {
    $html = [];
    $this->mock(PdfRenderer::class, function ($mock) use (&$html) {
        $mock->shouldReceive('fromHtml')->andReturnUsing(function (string $h) use (&$html) {
            $html[] = $h;

            return '%PDF-1.4 x';
        });
    });
    $default = app(BookletTemplates::class)->default();

    $this->actingAs(admin(twoFactor: true))->get("/livrets/modeles/{$default->id}/apercu.pdf")->assertOk()->assertHeader('Content-Type', 'application/pdf');

    expect($html[0])->toContain('Camille EXEMPLE')->toContain('Savoir-faire exemple')->toContain('Travaux effectués');
});

it('is reserved to the settings of admissions, and the former address leads there', function () {
    $this->actingAs(admin(twoFactor: true))->get('/admin/livret-apprentissage')->assertRedirect('/livrets/modeles');
    $this->actingAs(userWithPermissions(['sessions.booklets.manage']))->get('/livrets/modeles')->assertForbidden();
});
