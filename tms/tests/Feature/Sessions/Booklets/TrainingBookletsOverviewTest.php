<?php

use App\Modules\Catalogue\Training;
use App\Modules\Sessions\Booklets\Templates\BookletKind;
use App\Modules\Sessions\Booklets\Templates\BookletTemplates;
use App\Modules\Sessions\Booklets\Templates\TemplateParts;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;

require_once __DIR__.'/../Support/lot2a.php';
require_once __DIR__.'/../Support/planning.php';
require_once __DIR__.'/../Support/journal.php';

beforeEach(function () {
    plSetUp();
    Storage::fake('local');
    ['session' => $this->session, 'training' => $this->training] = sjGroup(['Adam', 'Blanc']);
    $this->actingAs($this->by = admin(twoFactor: true));
});

/** The « Par formation » rows, by DAS. */
function ovByDas(): array
{
    $rows = [];
    test()->get('/livrets/modeles')->assertOk()->assertInertia(function (AssertableInertia $p) use (&$rows) {
        $p->where('by_das', function ($groups) use (&$rows) {
            $rows = collect($groups)->map(fn ($g) => (array) $g)->all();

            return true;
        });
    });

    return $rows;
}

it('lists every active training by DAS, the booklet of each kind and why, and how many trainees it follows', function () {
    app(BookletTemplates::class)->save(null, ['kind' => 'centre', 'name' => 'Du DAS', 'team' => [], 'training_ids' => [], 'das_ids' => [$this->training->das_id],
        'parts' => TemplateParts::defaults(BookletKind::Centre)], $this->by);
    $off = Training::query()->create(['title' => 'Inactive', 'das_id' => $this->training->das_id, 'duration_hours' => '7.00', 'is_active' => false]);

    $groups = ovByDas();
    $group = collect($groups)->first(fn ($g) => collect($g['trainings'])->contains('id', $this->training->id));
    $row = collect($group['trainings'])->firstWhere('id', $this->training->id);

    expect($group['das'])->toBe($this->training->das->label)
        ->and(collect($groups)->flatMap(fn ($g) => array_column($g['trainings'], 'id'))->all())->not->toContain($off->id)
        ->and($row['alternance'])->toBe(['name' => "Livret d'apprentissage", 'why' => 'Livret par défaut'])
        ->and($row['centre'])->toBe(['name' => 'Du DAS', 'why' => 'Choisi pour le DAS '.$this->training->das->label, 'enabled' => true])
        ->and($row['trainees'])->toBe(2)
        ->and($row['href'])->toBe("/catalogue/{$this->training->id}")
        ->and($row['list_href'])->toBe("/livrets?formation={$this->training->id}");
});

it('reads the overview in a number of queries that does not grow with the trainings', function () {
    $count = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        test()->get('/livrets/modeles')->assertOk();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };
    $count(); // warm the caches of the first request
    $before = $count();
    foreach (range(1, 5) as $i) {
        sjGroup(["Autre{$i}"]);
        Training::query()->create(['title' => "Formation {$i}", 'das_id' => $this->training->das_id, 'duration_hours' => '7.00']);
    }

    expect($count())->toBe($before);
});
