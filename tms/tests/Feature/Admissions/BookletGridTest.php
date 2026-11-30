<?php

use App\Modules\Admissions\Booklet\BookletGrid;
use App\Modules\Catalogue\Competences;
use App\Modules\Catalogue\Training;
use App\Modules\Core\Companies\Company;
use App\Modules\Sessions\Dossiers\Dossier;
use App\Modules\Sessions\Enrolments\Enrolments;
use App\Modules\Sessions\Public\FollowUpBooklets;
use App\Modules\Sessions\Sessions\SessionWriter;

require_once __DIR__.'/Support/admissions.php';
require_once __DIR__.'/Support/booklet.php';

beforeEach(function () {
    adSetUp();
    Company::factory()->default()->create();
});

function bookletSkill(array $tree, string $title): array
{
    foreach ($tree['types'] as $at) {
        foreach ($at['competences'] as $cp) {
            foreach ($cp['skills'] as $skill) {
                if ($skill['title'] === $title) {
                    return $skill;
                }
            }
        }
    }

    return [];
}

it('marks a skill on the centre side and reads it back in the tree', function () {
    $c = bookletApprentice();
    $key = bookletSkill(app(BookletGrid::class)->tree($c), 'Peser les produits')['key'];

    $this->actingAs(bookletTrainerUser('Cauret'))->put("/admissions/livret/{$c->id}/grille", ['key' => $key, 'level' => 'ECA'])->assertRedirect();

    $skill = bookletSkill(app(BookletGrid::class)->tree($c), 'Peser les produits');
    expect($skill['centre'])->toBe('ECA')->and($skill['company'])->toBeNull();

    $this->actingAs(admin(twoFactor: true))->put("/admissions/livret/{$c->id}/grille", ['key' => $key, 'level' => ''])->assertRedirect();
    expect(bookletSkill(app(BookletGrid::class)->tree($c), 'Peser les produits')['centre'])->toBeNull();
});

it('refuses unknown levels and skills, and other trainers', function () {
    $c = bookletApprentice();
    $key = bookletSkill(app(BookletGrid::class)->tree($c), 'Peser les produits')['key'];
    $this->actingAs(admin(twoFactor: true))->put("/admissions/livret/{$c->id}/grille", ['key' => $key, 'level' => 'B'])->assertSessionHasErrors('level');
    $this->actingAs(admin(twoFactor: true))->put("/admissions/livret/{$c->id}/grille", ['key' => str_repeat('a', 64), 'level' => 'A'])->assertSessionHasErrors('key');
    $this->actingAs(bookletTrainerUser('Autre'))->put("/admissions/livret/{$c->id}/grille", ['key' => $key, 'level' => 'A'])->assertNotFound();
});

it('hides the marks of skills removed from the training and counts them', function () {
    $c = bookletApprentice();
    $grid = app(BookletGrid::class);
    $grid->set($c, bookletSkill($grid->tree($c), 'Peser les produits')['key'], BookletGrid::CENTRE, 'A', admin());
    Training::query()->whereKey($c->training_id)->update(['competences' => Competences::parse("AT Préparer et dresser des entrées\nCP Réaliser la mise en place des entrées\n- Tailler les légumes\n")]);

    $tree = $grid->tree($c);
    expect($tree['orphans'])->toBe(1)
        ->and(bookletSkill($tree, 'Peser les produits'))->toBe([])
        ->and(bookletSkill($tree, 'Tailler les légumes')['centre'])->toBeNull();
});

it('keys a skill whatever its case and spaces', function () {
    expect(BookletGrid::skillKey('AT  un', 'Cp', 'Peser'))->toBe(BookletGrid::skillKey('at un', 'CP ', ' peser'));
});

it('reads the grid of the contract training on both screens, even with a later session of another training', function () {
    $c = bookletApprentice();
    $other = adTraining('Barman');
    $other->update(['follow_up_booklet' => true, 'competences' => Competences::parse("AT Servir au bar\nCP Préparer les boissons\n- Doser les cocktails\n")]);
    $dossier = Dossier::query()->findOrFail($c->dossier_id);
    $line = $dossier->lines()->firstOrFail()->replicate();
    $line->forceFill(['training_id' => $other->id, 'label' => 'Barman', 'position' => 1])->save();
    $later = app(SessionWriter::class)->create([
        'training_id' => $other->id, 'kind' => 'inter', 'organisation_id' => null,
        'starts_on' => '2027-06-01', 'ends_on' => '2027-06-30', 'planned_hours' => '', 'location_kind' => 'remote',
        'location_text' => null, 'capacity' => 10, 'responsible_user_id' => null, 'status' => 'planned', 'notes' => null,
    ]);
    app(Enrolments::class)->enrol($dossier, $line, $later, $c->person_id);

    $keys = fn (array $tree) => collect($tree['types'])->flatMap(fn ($at) => collect($at['competences'])->flatMap(fn ($cp) => array_column($cp['skills'], 'key')))->all();
    $admissions = app(BookletGrid::class)->tree($c);
    expect($keys(FollowUpBooklets::grid($c->dossier_id, $c->person_id)))->toBe($keys($admissions))->not->toBeEmpty();

    $key = bookletSkill($admissions, 'Peser les produits')['key'];
    app(BookletGrid::class)->set($c, $key, 'centre', 'A', bookletTrainerUser('Cauret'));
    expect(bookletSkill(app(BookletGrid::class)->tree($c), 'Peser les produits')['centre'])->toBe('A');
});
