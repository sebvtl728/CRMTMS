<?php

use App\Modules\Core\Access\AccessScope;
use App\Modules\Core\Guide\GuideReader;
use App\Modules\Core\Guide\GuideSection;
use App\Modules\Core\Guide\UserGuide;

/**
 * @param  list<string>  $held
 * @param  array<string, AccessScope>  $scopes
 */
function guideFakeReader(array $held = [], array $scopes = [], bool $trainerOnly = false): GuideReader
{
    return new class($held, $scopes, $trainerOnly) implements GuideReader
    {
        public function __construct(private array $held, private array $scopes, private bool $trainerOnly) {}

        public function holds(string $permission): bool
        {
            return in_array($permission, $this->held, true);
        }

        public function scope(string $permission): ?AccessScope
        {
            return $this->scopes[$permission] ?? null;
        }

        public function roleLabel(): ?string
        {
            return null;
        }

        public function trainerOnly(): bool
        {
            return $this->trainerOnly;
        }
    };
}

function guideSectionKeys(array $chapters): array
{
    return array_map(fn ($c) => array_map(fn ($s) => $s['section']->key, $c['sections']), $chapters);
}

beforeEach(function () {
    $this->realSections = withoutGuideSections();
    $this->keys = [];
    $this->add = function (string $key, string $chapter = 'C', int $order = 1, array $requires = [], ?array $scopes = null, ?bool $trainerOnly = null) {
        UserGuide::register(new GuideSection($key, $chapter, $key, $order, "$key.md", $requires, $scopes, $trainerOnly));
        $this->keys[] = $key;
    };
});

afterEach(function () {
    foreach ($this->keys as $key) {
        UserGuide::forget($key);
    }
    restoreGuideSections($this->realSections);
});

it('shows a common section to everyone', function () {
    ($this->add)('t.common');

    expect(guideSectionKeys(UserGuide::for(guideFakeReader())))->toContain(['t.common']);
});

it('needs every required permission', function () {
    ($this->add)('t.both', 'T', 1, ['a.view', 'a.update']);

    expect(UserGuide::for(guideFakeReader(['a.view'])))->toBe([])
        ->and(guideSectionKeys(UserGuide::for(guideFakeReader(['a.view', 'a.update']))))->toBe([['t.both']]);
});

it('filters on the scope of the first permission', function () {
    ($this->add)('t.trainer', 'T', 1, ['a.view'], [AccessScope::Trainer]);
    ($this->add)('t.wide', 'W', 1, ['a.view'], [AccessScope::Own, AccessScope::Das, AccessScope::All]);

    $trainer = guideFakeReader(['a.view'], ['a.view' => AccessScope::Trainer]);
    $all = guideFakeReader(['a.view'], ['a.view' => AccessScope::All]);

    expect(guideSectionKeys(UserGuide::for($trainer)))->toBe([['t.trainer']])
        ->and(guideSectionKeys(UserGuide::for($all)))->toBe([['t.wide']]);
});

it('shows a section to its audience only: trainer-only readers, the others, or everyone', function () {
    ($this->add)('t.everyone', 'T', 1, ['a.view']);
    ($this->add)('t.trainer_only', 'T', 2, ['a.view'], null, true);
    ($this->add)('t.not_trainer', 'T', 3, ['a.view'], null, false);

    expect(guideSectionKeys(UserGuide::for(guideFakeReader(['a.view'], [], true))))->toBe([['t.everyone', 't.trainer_only']])
        ->and(guideSectionKeys(UserGuide::for(guideFakeReader(['a.view']))))->toBe([['t.everyone', 't.not_trainer']]);
});

it('orders chapters by first registration and sections by order', function () {
    ($this->add)('t.b2', 'Zeta', 2);
    ($this->add)('t.a1', 'Alpha', 1);
    ($this->add)('t.b1', 'Zeta', 1);

    $chapters = UserGuide::for(guideFakeReader());

    expect(array_column($chapters, 'chapter'))->toBe(['Zeta', 'Alpha'])
        ->and(guideSectionKeys($chapters))->toBe([['t.b1', 't.b2'], ['t.a1']]);
});

it('adds the scope note of the first permission', function () {
    ($this->add)('t.note', 'T', 1, ['a.view']);

    $sections = UserGuide::for(guideFakeReader(['a.view'], ['a.view' => AccessScope::Das]))[0]['sections'];

    expect($sections[0]['scope_note'])->toBe('Vous voyez les éléments des DAS que vous suivez.')
        ->and(UserGuide::scopeNote(AccessScope::Own))->toBe('Vous voyez les éléments dont vous êtes responsable ou que vous avez créés.')
        ->and(UserGuide::scopeNote(AccessScope::All))->toBe("Vous voyez tout l'organisme.")
        ->and(UserGuide::scopeNote(AccessScope::Trainer))->toBe('Vous voyez les séances que vous animez.');

    ($this->add)('t.plain');
    $plain = collect(UserGuide::for(guideFakeReader()))->flatMap(fn ($c) => $c['sections'])->firstWhere(fn ($s) => $s['section']->key === 't.plain');
    expect($plain['scope_note'])->toBeNull();
});

it('refuses a duplicate key', function () {
    ($this->add)('t.dup');

    expect(fn () => ($this->add)('t.dup', 'Autre chapitre'))->toThrow(LogicException::class);
});

it('accepts the same section again, in its place (the application boots again for each test)', function () {
    ($this->add)('t.same', 'A');
    ($this->add)('t.other', 'B');
    ($this->add)('t.same', 'A');

    expect(array_column(UserGuide::for(guideFakeReader()), 'chapter'))->toBe(['A', 'B']);
});
