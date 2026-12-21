<?php

use App\Modules\Core\Access\AccessScope;
use App\Modules\Sessions\Modules\SessionModule;
use App\Modules\Sessions\Modules\SessionModules;
use App\Modules\Sessions\Permissions;
use App\Modules\Sessions\Planning\PlacementPeriods;
use App\Modules\Sessions\Planning\Seance;
use App\Modules\Sessions\Planning\Seances;
use App\Modules\Sessions\Resources\ClosurePeriod;
use App\Modules\Sessions\Sessions\TrainingSession;
use App\Modules\Sessions\Trainers\Trainers;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/Support/lot2a.php';
require_once __DIR__.'/Support/planning.php';

beforeEach(function () {
    plSetUp();
});

/**
 * The recap the « Planning » tab of the session receives.
 *
 * @return array<string, mixed>|null
 */
function prRecap(TrainingSession $session): ?array
{
    return test()->get("/sessions/{$session->id}?etape=planning")->assertOk()->viewData('page')['props']['planning']['recap'];
}

/**
 * The points to check of the recap: kind => texts.
 *
 * @return array<string, list<string>>
 */
function prPoints(TrainingSession $session): array
{
    return collect(prRecap($session)['points'])->mapWithKeys(fn (array $p) => [$p['type'] => array_column($p['items'], 'text')])->all();
}

/** A séance of 7 h (a morning, an afternoon) on each day. */
function prDays(SessionModule $module, string ...$days): void
{
    foreach ($days as $day) {
        plSeance($module, $day, '09:00', '12:30');
        plSeance($module, $day, '13:30', '17:00');
    }
}

it('sums up a clean planning, without any point to check', function () {
    $session = plSession('2026-09-01', '2026-09-30');
    prDays(plModule($session), '2026-09-07', '2026-09-08', '2026-09-09');
    $this->actingAs(plManager());

    expect(prRecap($session))->toBe([
        'seances' => 6,
        'scheduled' => '21 h',
        'planned' => '21 h',
        'first' => '2026-09-07',
        'last' => '2026-09-09',
        'points' => [],
    ]);
});

it('has no recap without a planned séance', function () {
    $session = plSession();
    $seance = plSeance(plModule($session), '2026-09-07');
    app(Seances::class)->cancel($seance, 'Erreur');
    $this->actingAs(plManager());

    expect(prRecap($session))->toBeNull();
});

it('points at the séances out of the dates of the session', function () {
    $session = plSession('2026-09-01', '2026-09-30');
    prDays(plModule($session), '2026-09-07', '2026-09-08', '2026-09-09');
    TrainingSession::query()->whereKey($session->id)->update(['starts_on' => '2026-09-08']);
    $this->actingAs(plManager());

    expect(prRecap($session)['points'])->toBe([[
        'type' => 'outside',
        'title' => 'Hors des dates de la session',
        'items' => [['text' => 'lun. 07/09/2026', 'date' => '2026-09-07', 'end' => '2026-09-07']],
    ]]);
});

it('points at weekends, public holidays, closures and placements', function () {
    $session = plSession('2026-11-01', '2026-11-30');
    ClosurePeriod::query()->create(['starts_on' => '2026-11-12', 'ends_on' => '2026-11-12', 'label' => 'Pont']);
    PlacementPeriods::save($session, ['label' => 'Stage', 'starts_on' => '2026-11-13', 'ends_on' => '2026-11-13']);
    $module = plModule($session);
    prDays($module, '2026-11-11', '2026-11-12', '2026-11-13', '2026-11-14');
    $this->actingAs(plManager());

    expect(collect(prPoints($session))->except('hours')->all())->toBe([
        'weekend' => ['sam. 14/11/2026'],
        'holiday' => ['mer. 11/11/2026 (Armistice 1918)'],
        'closure' => ['jeu. 12/11/2026 (Pont)'],
        'placement' => ['ven. 13/11/2026'],
    ]);
});

it('points at overlapping séances once a day, and at days of more than 8 h', function () {
    $session = plSession();
    $module = plModule($session);
    plSeance($module, '2026-09-07', '09:00', '12:00');
    plSeance($module, '2026-09-07', '11:00', '13:00');
    plSeance($module, '2026-09-08', '08:00', '18:00', ['break_minutes' => 60]);
    plSeance($module, '2026-09-09', '09:00', '17:00');
    $this->actingAs(plManager());

    expect(collect(prPoints($session))->except('hours')->all())->toBe([
        'seance_overlap' => ['lun. 07/09/2026'],
        'long_day' => ['mar. 08/09/2026 (9 h)'],
    ]);
});

it('points at a usual day left empty, never at a day the rhythm leaves free', function () {
    $session = plSession('2026-09-01', '2026-10-30');
    // Mondays, Wednesdays and Fridays; Wednesday 16 is missing.
    prDays(plModule($session), '2026-09-07', '2026-09-09', '2026-09-11', '2026-09-14', '2026-09-18', '2026-09-21', '2026-09-23');
    $this->actingAs(plManager());

    expect(collect(prPoints($session))->except('hours')->all())->toBe(['empty_day' => ['mer. 16/09/2026']]);
});

it('points at the empty weeks as one stretch, closures and placements aside', function () {
    $session = plSession('2026-09-01', '2026-12-18');
    $module = plModule($session);
    prDays($module, '2026-09-07', '2026-09-28', '2026-10-12');
    ClosurePeriod::query()->create(['starts_on' => '2026-10-05', 'ends_on' => '2026-10-09', 'label' => 'Fermeture']);
    $this->actingAs(plManager());

    expect(prRecap($session)['points'])->toBe([[
        'type' => 'empty_week',
        'title' => 'Semaines sans séance',
        'items' => [['text' => 'du 14/09/2026 au 25/09/2026', 'date' => '2026-09-14', 'end' => '2026-09-25']],
    ]]);

    PlacementPeriods::save($session, ['label' => 'Stage', 'starts_on' => '2026-09-14', 'ends_on' => '2026-09-25']);
    expect(prPoints($session))->toBe([]);
});

it('keeps silent on the regular weeks in company of an alternance, not on a longer one', function () {
    $session = plSession('2026-09-01', '2027-06-30');
    $module = plModule($session);
    // One week out of three, then a stretch of three weeks instead of two.
    foreach (['2026-09-07', '2026-09-28', '2026-10-19', '2026-11-16'] as $day) {
        plSeance($module, $day);
    }
    $this->actingAs(plManager());

    expect(prPoints($session)['empty_week'])->toBe(['du 26/10/2026 au 13/11/2026']);
});

it('points at the modules whose séances do not make their hours', function () {
    $session = plSession();
    $module = plModule($session);
    app(SessionModules::class)->save($session, ['title' => 'Hygiène', 'planned_hours' => '7', 'dating_mode' => 'seances']);
    prDays($module, '2026-09-07', '2026-09-08');
    $this->actingAs(plManager());

    $recap = prRecap($session);
    expect($recap['scheduled'])->toBe('14 h')->and($recap['planned'])->toBe('28 h')
        ->and($recap['points'])->toHaveCount(1)
        ->and($recap['points'][0]['type'])->toBe('hours')
        ->and($recap['points'][0]['items'])->toBe([
            ['text' => "{$module->title} : 14 h planifiées pour 21 h prévues", 'date' => '2026-09-08', 'end' => '2026-09-08'],
            ['text' => 'Hygiène : 0 h planifiées pour 7 h prévues', 'date' => null, 'end' => null],
        ]);
});

it('follows each change of the planning', function () {
    $session = plSession();
    $module = plModule($session);
    prDays($module, '2026-09-07', '2026-09-08');
    $seance = plSeance($module, '2026-09-12', '09:00', '16:00');
    $this->actingAs(plManager());
    expect(prPoints($session))->toBe(['weekend' => ['sam. 12/09/2026']]);

    $this->put("/sessions/{$session->id}/seances/{$seance->id}", [
        'session_module_id' => $module->id, 'date' => '2026-09-09', 'starts_at' => '09:00', 'ends_at' => '16:00',
    ])->assertRedirect()->assertSessionHasNoErrors();
    expect(prPoints($session))->toBe([]);

    $this->delete("/sessions/{$session->id}/seances/{$seance->id}")->assertRedirect();
    expect(array_keys(prPoints($session)))->toBe(['hours']);
});

it('gives no recap to a trainer, who only sees his own séances', function () {
    $session = plSession();
    $user = l2User([Permissions::SESSIONS_VIEW => null, Permissions::SEANCES_VIEW => AccessScope::Trainer]);
    $trainer = plTrainer();
    Trainers::link($trainer, $user);
    $module = plModule($session);
    plSeance($module, '2026-09-07', extra: ['trainer_id' => $trainer->id]);
    plSeance($module, '2026-09-08');
    $this->actingAs($user);

    $planning = $this->get("/sessions/{$session->id}?etape=planning")->assertOk()->viewData('page')['props']['planning'];
    expect($planning['seances'])->toHaveCount(1)->and($planning['recap'])->toBeNull();
});

it('reads the recap with a number of queries independent of the séances', function () {
    $session = plSession('2026-09-01', '2026-10-30');
    $module = plModule($session);
    plSeance($module, '2026-09-07');
    plSeance($module, '2026-09-09');
    $this->actingAs(plManager());
    $count = function () use ($session): int {
        prRecap($session);
        Cache::flush();
        DB::flushQueryLog();
        DB::enableQueryLog();
        prRecap($session);
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };
    $few = $count();

    prDays($module, '2026-09-08', '2026-09-12', '2026-09-21', '2026-09-30', '2026-10-14');
    expect(Seance::query()->count())->toBe(12)->and($count())->toBe($few);
});
