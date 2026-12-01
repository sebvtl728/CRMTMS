<?php

use App\Modules\Core\Guide\GuideRenderer;
use App\Modules\Core\Guide\GuideSection;
use Illuminate\Support\Facades\Cache;

function guideSectionFor(string $file): GuideSection
{
    config()->set('guide.path', base_path('tests/Fixtures/guide'));

    return new GuideSection('k', 'Chapitre', 'Titre', 1, $file);
}

it('renders markdown to html', function () {
    expect(app(GuideRenderer::class)->html(guideSectionFor('simple.md')))->toContain('<h2>Titre</h2>');
});

it('resolves capture images', function () {
    $html = app(GuideRenderer::class)->html(guideSectionFor('simple.md'));

    expect($html)->toContain('src="/guide/captures/crm-devis-liste.png"')->toContain('alt="Liste"');
});

it('escapes raw html', function () {
    $html = app(GuideRenderer::class)->html(guideSectionFor('raw-html.md'));

    expect($html)->not->toContain('<img')->toContain('&lt;img');
});

it('drops javascript links', function () {
    expect(app(GuideRenderer::class)->html(guideSectionFor('js-link.md')))->not->toContain('href="javascript:');
});

it('lists the captures of a file', function () {
    $markdown = file_get_contents(base_path('tests/Fixtures/guide/simple.md'));

    expect((new GuideRenderer)->captures($markdown))->toBe(['crm-devis-liste', 'crm-fiche']);
});

it('drops the leading title, already shown by the page', function () {
    $html = app(GuideRenderer::class)->html(guideSectionFor('titled.md'));

    expect($html)->not->toContain('Titre de la rubrique')
        ->toStartWith('<p><strong>À quoi ça sert</strong>')
        ->toContain('<h1>Autre titre</h1>');
});

it('names the absent file of a section', function () {
    expect(fn () => app(GuideRenderer::class)->html(guideSectionFor('absent.md')))
        ->toThrow(RuntimeException::class, 'Guide section file not found: absent.md');
});

it('ignores the html cached by an earlier renderer', function () {
    $section = guideSectionFor('simple.md');
    $markdown = preg_replace('/\A# [^\n]*\n?/', '', (string) file_get_contents(GuideRenderer::root().'/simple.md'));
    Cache::put('guide:html:'.sha1($markdown), 'stale', now()->addDay());

    expect(app(GuideRenderer::class)->html($section))->not->toBe('stale')->toContain('<h2>Titre</h2>');
});
