<?php

use App\Modules\Core\Todo\TodoSources;
use App\Modules\Crm\People\Person;
use App\Modules\Sessions\Booklets\CentrePages;
use App\Modules\Sessions\Permissions;
use Carbon\CarbonImmutable;

require_once __DIR__.'/../Support/lot2a.php';
require_once __DIR__.'/../Support/planning.php';
require_once __DIR__.'/../Support/booklets.php';

beforeEach(function () {
    plSetUp();
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-15 10:00', 'Europe/Paris'));
});

afterEach(fn () => CarbonImmutable::setTestNow());

it('counts every booklet with a centre page of a month ended over 30 days ago not visaed (not only apprentices)', function () {
    $training = l2Training();
    $training->forceFill(['follow_up_booklet' => true])->save();
    $dossier = l2Dossier(null, $training);
    $person = Person::query()->create(['first_name' => 'Léa', 'last_name' => 'Durand']);
    $session = plSession('2026-09-01', '2026-11-30');
    plSeance(plModule($session), '2026-09-10', '09:00', '12:00');
    plSeance(plModule($session), '2026-10-20', '09:00', '12:00'); // October ended 15 days ago: not yet
    l2Enrol($dossier, $session, $person);
    $user = userWithPermissions([Permissions::BOOKLETS_MANAGE]);
    $count = fn () => collect(TodoSources::for($user))->firstWhere('key', 'sessions.booklet_visa')['count'] ?? null;

    expect($count())->toBe(1);
    CentrePages::visa($dossier->id, $person->id, '2026-09', $user);
    expect($count())->toBe(0)
        ->and(collect(TodoSources::for(userWithPermissions([Permissions::SESSIONS_VIEW])))->firstWhere('key', 'sessions.booklet_visa'))->toBeNull();

    // A trainee anonymised is never counted.
    CentrePages::unvisa($dossier->id, $person->id, '2026-09', $user);
    $person->forceFill(['anonymised_at' => now()])->save();
    expect($count())->toBe(0);
});
