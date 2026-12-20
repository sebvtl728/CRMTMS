<?php

use App\Modules\Catalogue\Training;
use App\Modules\Crm\People\Person;
use App\Modules\Sessions\Booklets\FollowUpEvaluation;
use App\Modules\Sessions\Booklets\FollowUpGrid;
use App\Modules\Sessions\Dossiers\Dossier;
use App\Modules\Sessions\Enrolments\Enrolment;
use App\Modules\Sessions\Enrolments\Enrolments;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

require_once __DIR__.'/../Support/lot2a.php';
require_once __DIR__.'/../Support/planning.php';

beforeEach(fn () => plSetUp());

const FG_GRID = [
    ['title' => 'Accueil', 'competences' => [
        ['title' => 'Recevoir le client', 'skills' => ['Saluer', 'Orienter']],
    ]],
];

/**
 * A trainee enrolled in an old session of training A, then a more recent one of training B (the grid).
 *
 * @return array{0: Dossier, 1: Person, 2: Training}
 */
function fgTrainee(): array
{
    $old = l2Training('Ancienne formation');
    $old->forceFill(['competences' => [['title' => 'Autre', 'competences' => [['title' => 'X', 'skills' => ['Y']]]]]])->save();
    $grid = l2Training('Réception');
    $grid->forceFill(['competences' => FG_GRID])->save();
    $line = fn (Training $t) => ['kind' => 'training', 'training_id' => $t->id, 'label' => $t->title, 'quantity' => '1',
        'unit' => 'forfait', 'unit_price' => '1000', 'discount_percent' => '', 'pricing_mode' => 'per_trainee'];
    $dossier = l2Dossier(null, $grid, ['lines' => [$line($grid), $line($old)]]);
    $person = Person::query()->create(['first_name' => 'Léa', 'last_name' => 'Durand']);
    foreach ([[$grid, '2026-10-01', '2026-10-30'], [$old, '2026-09-01', '2026-09-30']] as [$training, $from, $to]) {
        app(Enrolments::class)->enrol($dossier, $dossier->lines()->where('training_id', $training->id)->firstOrFail(),
            l2Session($training, ['starts_on' => $from, 'ends_on' => $to]), $person->id);
    }

    return [$dossier, $person, $grid];
}

it('builds the grid of the training of the most recent session, with the marks of the sides asked', function () {
    [$dossier, $person] = fgTrainee();
    $grid = app(FollowUpGrid::class);
    $key = FollowUpGrid::skillKey('Accueil', 'Recevoir le client', 'Saluer');

    $grid->set($dossier->id, $person->id, $key, 'centre', 'ECA', plManager());
    $grid->set($dossier->id, $person->id, $key, 'centre', 'A', null);

    $tree = $grid->tree($dossier->id, $person->id, ['centre']);
    expect($tree['types'])->toHaveCount(1)
        ->and($tree['types'][0]['title'])->toBe('Accueil')
        ->and($tree['types'][0]['competences'][0]['skills'])->toBe([
            ['key' => $key, 'title' => 'Saluer', 'centre' => 'A'],
            ['key' => FollowUpGrid::skillKey('Accueil', 'Recevoir le client', 'Orienter'), 'title' => 'Orienter', 'centre' => null],
        ])
        ->and($tree['orphans'])->toBe(0)
        ->and(FollowUpEvaluation::query()->where('dossier_id', $dossier->id)->count())->toBe(1)
        ->and($grid->tree($dossier->id, $person->id, ['centre', 'company'])['types'][0]['competences'][0]['skills'][0])
        ->toBe(['key' => $key, 'title' => 'Saluer', 'centre' => 'A', 'company' => null]);

    $grid->set($dossier->id, $person->id, $key, 'centre', null, null);
    expect(FollowUpEvaluation::query()->where('dossier_id', $dossier->id)->count())->toBe(0);
});

it('keeps and counts the marks of a skill removed from the training', function () {
    [$dossier, $person, $training] = fgTrainee();
    $grid = app(FollowUpGrid::class);
    $grid->set($dossier->id, $person->id, FollowUpGrid::skillKey('Accueil', 'Recevoir le client', 'Orienter'), 'centre', 'NA', null);

    $training->forceFill(['competences' => [['title' => 'Accueil', 'competences' => [['title' => 'Recevoir le client', 'skills' => ['Saluer']]]]]])->save();

    expect($grid->tree($dossier->id, $person->id, ['centre'])['orphans'])->toBe(1)
        ->and($grid->tree($dossier->id, $person->id, ['company'])['orphans'])->toBe(0);
});

it('refuses an unknown skill, side or level (422)', function (string $field, Closure $call) {
    [$dossier, $person] = fgTrainee();

    expect(fn () => $call(app(FollowUpGrid::class), $dossier, $person))
        ->toThrow(ValidationException::class);
})->with([
    'skill' => ['key', fn ($g, $d, $p) => $g->set($d->id, $p->id, str_repeat('a', 64), 'centre', 'A', null)],
    'side' => ['side', fn ($g, $d, $p) => $g->set($d->id, $p->id, FollowUpGrid::skillKey('Accueil', 'Recevoir le client', 'Saluer'), 'trainee', 'A', null)],
    'level' => ['level', fn ($g, $d, $p) => $g->set($d->id, $p->id, FollowUpGrid::skillKey('Accueil', 'Recevoir le client', 'Saluer'), 'centre', 'B', null)],
]);

it('keeps the saved marks visible once no enrolment is live, and has no grid without any enrolment', function () {
    [$dossier, $person] = fgTrainee();
    $grid = app(FollowUpGrid::class);
    $key = FollowUpGrid::skillKey('Accueil', 'Recevoir le client', 'Saluer');
    $grid->set($dossier->id, $person->id, $key, 'centre', 'A', null);
    Enrolment::query()->where('dossier_id', $dossier->id)->update(['status' => 'cancelled']);

    $tree = $grid->tree($dossier->id, $person->id, ['centre']);
    expect($tree['types'][0]['competences'][0]['skills'][0])->toBe(['key' => $key, 'title' => 'Saluer', 'centre' => 'A'])
        ->and($tree['orphans'])->toBe(0);

    $stranger = Person::query()->create(['first_name' => 'Paul', 'last_name' => 'Petit']);
    expect($grid->tree($dossier->id, $stranger->id, ['centre']))->toBe(['types' => [], 'orphans' => 0]);
});

it('marks a whole competence on the centre side, apart from its skills', function () {
    [$dossier, $person] = fgTrainee();
    $grid = app(FollowUpGrid::class);
    $key = FollowUpGrid::competenceKey('Accueil', 'Recevoir  le client');
    $skill = FollowUpGrid::skillKey('Accueil', 'Recevoir le client', 'Saluer');

    $grid->set($dossier->id, $person->id, $skill, 'centre', 'NA', null);
    $grid->set($dossier->id, $person->id, $key, 'centre', 'A', plManager());

    $tree = $grid->tree($dossier->id, $person->id, ['centre', 'company']);
    $competence = $tree['types'][0]['competences'][0];
    expect($competence['key'])->toBe($key)
        ->and($competence['centre'])->toBe('A')
        ->and($competence)->not->toHaveKey('company')
        // Typed, never computed: the marks of the skills stay as they are.
        ->and($competence['skills'][0]['centre'])->toBe('NA')
        ->and($tree['orphans'])->toBe(0)
        ->and($key)->not->toBe(FollowUpGrid::skillKey('competence', 'Accueil', 'Recevoir le client'));
});

it('leaves the mark of a competence to the centre: refused for the company and a placement', function () {
    [$dossier, $person] = fgTrainee();
    $key = FollowUpGrid::competenceKey('Accueil', 'Recevoir le client');

    expect(fn () => app(FollowUpGrid::class)->set($dossier->id, $person->id, $key, 'company', 'A', null))->toThrow(ValidationException::class)
        ->and(fn () => app(FollowUpGrid::class)->setPlacement($dossier->id, $person->id, (string) Str::uuid7(), $key, 'A', null))->toThrow(ValidationException::class);
});

it('reads the keys and the centre marks of a whole group as the booklet of each does', function () {
    [$dossier, $person, $training] = fgTrainee();
    $grid = app(FollowUpGrid::class);
    $key = FollowUpGrid::competenceKey('Accueil', 'Recevoir le client');
    $grid->set($dossier->id, $person->id, $key, 'centre', 'ECA', null);
    $pair = ['dossier_id' => $dossier->id, 'person_id' => $person->id];
    $id = $dossier->id.'|'.$person->id;

    expect($grid->marksMany([$pair])[$id])->toBe([$key => 'ECA'])
        ->and(array_keys($grid->keysMany([$pair])[$id]))->toBe([$key,
            FollowUpGrid::skillKey('Accueil', 'Recevoir le client', 'Saluer'), FollowUpGrid::skillKey('Accueil', 'Recevoir le client', 'Orienter')])
        ->and(array_column($grid->ofTraining($training->id)[0]['competences'], 'key'))->toBe([$key]);
});
