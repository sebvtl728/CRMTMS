<?php

use App\Modules\Core\Access\AccessScope;
use App\Modules\Core\Access\Permissions;
use App\Modules\Core\Guide\GuideRenderer;
use App\Modules\Core\Guide\GuideSection;
use App\Modules\Core\Guide\UserGuide;

/**
 * The user guide covers every right: a new permission (or a new scope of a
 * permission) cannot arrive without the section that explains it. Only the
 * real sections are read: the tests that register fake ones forget them.
 */

/** @return list<string> the Markdown files of the guide, relative to its root */
function guideMarkdownFiles(): array
{
    $root = GuideRenderer::root();
    $files = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)) as $file) {
        if ($file->getExtension() === 'md') {
            $files[] = substr($file->getPathname(), strlen($root) + 1);
        }
    }
    sort($files);

    return $files;
}

/**
 * A right is covered only by a section it opens (first right): someone who
 * holds it without the other rights of a section would not see that section.
 * The audience (trainer-only readers or not) does not count: a section shown
 * to the trainers only still explains the right to them.
 */
function guideCovers(GuideSection $section, string $permission, ?AccessScope $scope): bool
{
    if (($section->requires[0] ?? null) !== $permission) {
        return false;
    }

    return $section->scopes === null || ($scope !== null && in_array($scope, $section->scopes, true));
}

it('counts a right as covered only by a section it opens', function () {
    $section = new GuideSection('k', 'Chapitre', 'Titre', 1, 'f.md', ['a.view', 'b.view'], [AccessScope::Own]);

    expect(guideCovers($section, 'a.view', AccessScope::Own))->toBeTrue()
        ->and(guideCovers($section, 'a.view', AccessScope::All))->toBeFalse()
        ->and(guideCovers($section, 'a.view', null))->toBeFalse()
        ->and(guideCovers(new GuideSection('k', 'C', 'T', 1, 'f.md', ['a.view'], null, true), 'a.view', AccessScope::Own))->toBeTrue()
        ->and(guideCovers($section, 'b.view', AccessScope::Own))->toBeFalse()
        ->and(guideCovers($section, 'b.view', null))->toBeFalse();
});

it('covers every permission and each of its scopes with a section', function () {
    $sections = UserGuide::sections();
    $missing = [];
    foreach (Permissions::all() as $permission) {
        $scopes = Permissions::scopesFor($permission);
        foreach ($scopes === [] ? [null] : $scopes as $scope) {
            $covered = array_filter($sections, fn (GuideSection $s) => guideCovers($s, $permission, $scope));
            if ($covered === []) {
                $missing[] = $scope === null ? $permission : "{$permission} / {$scope->value}";
            }
        }
    }

    expect($missing)->toBe([], "Droits sans section dans le guide :\n".implode("\n", $missing));
});

it('finds the file of every section', function () {
    $absent = array_values(array_filter(
        array_map(fn (GuideSection $s) => $s->file, UserGuide::sections()),
        fn (string $file) => ! is_file(GuideRenderer::root().'/'.$file),
    ));

    expect(UserGuide::sections())->not->toBe([])
        ->and($absent)->toBe([], "Fichiers absents :\n".implode("\n", $absent));
});

it('renders every section, titled by its first line, its captures resolved', function () {
    foreach (UserGuide::sections() as $section) {
        expect((string) file_get_contents(GuideRenderer::root().'/'.$section->file))->toStartWith('# ')
            ->and(str_contains(app(GuideRenderer::class)->html($section), 'capture:'))->toBeFalse();
    }
});

it('opens the guide with « Prise en main » and closes it with « Administration »', function () {
    $chapters = array_values(array_unique(array_map(fn (GuideSection $s) => $s->chapter, UserGuide::sections())));

    expect($chapters[0])->toBe('Prise en main')
        ->and($chapters[count($chapters) - 1])->toBe('Administration');
});

it('finds every cited capture', function () {
    $absent = [];
    foreach (guideMarkdownFiles() as $file) {
        foreach (app(GuideRenderer::class)->captures((string) file_get_contents(GuideRenderer::root().'/'.$file)) as $capture) {
            if (! is_file(public_path("guide/captures/{$capture}.png"))) {
                $absent[] = "{$file} : {$capture}";
            }
        }
    }

    expect($absent)->toBe([], "Captures absentes (npm run guide:captures) :\n".implode("\n", $absent));
});

it('never names a permission in the guide', function () {
    $named = [];
    foreach (guideMarkdownFiles() as $file) {
        $text = (string) file_get_contents(GuideRenderer::root().'/'.$file);
        preg_match_all('/\b[a-z]+\.[a-z_]+\.(view|update|delete|manage)\b/', $text, $matches);
        $found = $matches[0];
        foreach (Permissions::all() as $permission) {
            if (preg_match('/(?<!\w|\w\.)'.preg_quote($permission, '/').'(?!\w|\.\w)/', $text) === 1) {
                $found[] = $permission;
            }
        }
        if ($found !== []) {
            $named[] = "{$file} : ".implode(', ', array_unique($found));
        }
    }

    expect($named)->toBe([], "Noms de droits dans le guide :\n".implode("\n", $named));
});
