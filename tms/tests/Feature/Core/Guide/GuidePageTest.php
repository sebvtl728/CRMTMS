<?php

use App\Modules\Core\Guide\GuideSection;
use App\Modules\Core\Guide\GuideSettings;
use App\Modules\Core\Guide\UserGuide;
use App\Modules\Core\Tenancy\Tenant;
use App\Modules\Core\Users\User;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;

beforeEach(function () {
    tenant();
    config(['guide.path' => base_path('tests/Fixtures/guide')]);
    $this->realSections = withoutGuideSections();
    UserGuide::register(new GuideSection('test.general', 'Général', 'Prise en main', 1, 'simple.md'));
    UserGuide::register(new GuideSection('test.quotes', 'Devis', 'Les devis', 1, 'simple.md', ['crm.quotes.view']));
});

afterEach(function () {
    UserGuide::forget('test.general');
    UserGuide::forget('test.quotes');
    restoreGuideSections($this->realSections);
});

it('requires authentication', function () {
    $this->get('/aide')->assertRedirect('/login');
});

it('shows only the sections of the user permissions', function () {
    $this->actingAs(userWithPermissions(['catalogue.view']))->get('/aide')->assertOk()
        ->assertInertia(fn (AssertableInertia $p) => $p->component('guide/show')
            ->has('document.chapters', 1)
            ->where('document.chapters.0.title', 'Général')
            ->where('document.chapters.0.slug', 'general')
            ->where('document.chapters.0.sections.0.key', 'test.general')
            ->where('document.chapters.0.sections.0.html', fn ($html) => str_contains($html, '<h2>Titre</h2>')));

    $this->actingAs(userWithPermissions(['crm.quotes.view']))->get('/aide')->assertOk()
        ->assertInertia(fn (AssertableInertia $p) => $p->has('document.chapters', 2));
});

it('shows the welcome text as plain text', function () {
    GuideSettings::save(['welcome' => '<script>x</script> **gras**', 'contact' => 'Marie, poste 12']);

    $this->actingAs(userWithPermissions(['catalogue.view']))->get('/aide')->assertOk()
        ->assertInertia(fn (AssertableInertia $p) => $p
            ->where('settings.welcome', '<script>x</script> **gras**')
            ->where('settings.contact', 'Marie, poste 12'));
});

it('works for a user without role', function () {
    $this->actingAs(User::factory()->create())->get('/aide')->assertOk()
        ->assertInertia(fn (AssertableInertia $p) => $p->component('guide/show')
            ->where('document.role', null)
            ->has('document.chapters', 1));
});

it('names the role of the user', function () {
    $this->actingAs(admin(twoFactor: true))->get('/aide')->assertOk()
        ->assertInertia(fn (AssertableInertia $p) => $p->where('document.role', fn ($r) => is_string($r) && $r !== ''));
});

it('keeps the settings of each organisme apart', function () {
    GuideSettings::save(['welcome' => 'Bonjour A']);
    expect(GuideSettings::get())->toBe(['welcome' => 'Bonjour A', 'contact' => '']);

    inTenant(Tenant::factory()->create());
    expect(GuideSettings::get())->toBe(['welcome' => '', 'contact' => '']);
});

it('refuses texts that are too long', function () {
    expect(fn () => GuideSettings::save(['welcome' => str_repeat('a', 2001)]))->toThrow(ValidationException::class, '2 000 caractères au plus.');
    expect(fn () => GuideSettings::save(['contact' => str_repeat('a', 301)]))->toThrow(ValidationException::class, '300 caractères au plus.');
});
