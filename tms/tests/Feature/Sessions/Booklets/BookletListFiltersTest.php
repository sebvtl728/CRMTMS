<?php

use App\Modules\Core\Access\AccessScope;
use App\Modules\Crm\People\Person;
use App\Modules\Sessions\Dossiers\Dossier;
use App\Modules\Sessions\Permissions;
use App\Modules\Sessions\Public\Paperwork;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;

require_once __DIR__.'/../Support/lot2a.php';
require_once __DIR__.'/../Support/planning.php';
require_once __DIR__.'/../Support/journal.php';

beforeEach(function () {
    plSetUp();
    Storage::fake('local');
    // FLE: booklet on, two trainees; Anglais (another DAS): booklet off, one trainee.
    ['session' => $this->session, 'training' => $this->training] = sjGroup(['Adam', 'Blanc']);
    $this->off = l2Training('Anglais', 'Compétences transversales');
    $this->offSession = l2Session($this->off, ['starts_on' => '2026-10-01', 'ends_on' => '2026-11-30']);
    l2Enrol(l2Dossier(null, $this->off), $this->offSession, Person::query()->create(['first_name' => 'Léo', 'last_name' => 'Carré']));
    $this->actingAs($this->by = admin(twoFactor: true));
});

/** @return array<string, mixed> the props of the list at $query */
function lfProps(string $query = ''): array
{
    $props = [];
    test()->get('/livrets'.$query)->assertOk()->assertInertia(function (AssertableInertia $p) use (&$props) {
        $props = $p->toArray()['props'];
    });

    return $props;
}

it('filters the booklets by training and by DAS, and offers both lists', function () {
    $other = sjGroup(['Dumas'], ['2026-10-06']);
    $props = lfProps("?formation={$this->training->id}");

    expect(array_column($props['rows'], 'trainee'))->toHaveCount(3)
        ->and($props['formation'])->toBe($this->training->id)
        ->and(collect($props['formation_options'])->pluck('value')->all())->toContain($this->training->id)
        ->and(collect($props['das_options'])->pluck('value')->all())->toContain($this->training->das_id);

    expect(lfProps("?das={$this->off->das_id}")['rows'])->toBe([])
        ->and(lfProps("?das={$this->training->das_id}")['rows'])->toHaveCount(3);
    expect($other['training']->id)->toBe($this->training->id);
});

it('says why a trainee of the session or the training has no booklet, with the way to turn it on', function () {
    $props = lfProps("?session={$this->offSession->id}");

    expect($props['rows'])->toBe([])
        ->and($props['missing'])->toHaveCount(1)
        ->and($props['missing'][0])->toMatchArray(['trainee' => 'Léo Carré', 'training' => 'Anglais',
            'reason' => 'Livret désactivé pour les stagiaires hors alternance de cette formation.', 'settings_href' => "/catalogue/{$this->off->id}"])
        ->and(lfProps("?formation={$this->off->id}")['missing'])->toHaveCount(1)
        // Without a session or a training, nothing is listed as missing.
        ->and(lfProps()['missing'])->toBe([]);
});

it('never tells a missing booklet out of the scope of the user', function () {
    $das = l2User([Permissions::BOOKLETS_MANAGE => AccessScope::Das]);
    followDas($das, $this->training->das);
    $this->actingAs($das);

    expect(lfProps("?session={$this->offSession->id}")['missing'])->toBe([])
        ->and(lfProps("?session={$this->session->id}")['rows'])->toHaveCount(2);
});

it('gives the session page a link to the booklets of its group', function () {
    $this->get("/sessions/{$this->session->id}")->assertInertia(fn (AssertableInertia $p) => $p
        ->where('booklets_href', "/livrets?session={$this->session->id}"));
});

it('files an apprentice without session under the training of his contract, read in SQL', function () {
    $dossier = l2Dossier(null, $this->training);
    $apprentice = Person::query()->create(['first_name' => 'Ali', 'last_name' => 'Zola']);
    Paperwork::registerAlternanceParcours(fn () => Dossier::query()->whereKey($dossier->id)
        ->selectRaw('id as dossier_id, ?::uuid as person_id, ?::uuid as training_id', [$apprentice->id, $this->training->id])->toBase());
    Paperwork::registerAlternanceMany(fn (array $ids) => array_fill_keys(array_intersect($ids, [$dossier->id]), ['training_id' => $this->training->id, 'apprentice_person_id' => $apprentice->id]));

    expect(array_column(lfProps("?formation={$this->training->id}")['rows'], 'trainee'))->toContain('Ali Zola')
        ->and(array_column(lfProps("?formation={$this->off->id}")['rows'], 'trainee'))->not->toContain('Ali Zola');
});
