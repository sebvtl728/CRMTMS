<?php

use App\Modules\Sessions\Attendance\Attendances;
use App\Modules\Sessions\Attendance\Closures;
use App\Modules\Sessions\Public\RealisedHours;

require_once __DIR__.'/Support/lot2a.php';
require_once __DIR__.'/Support/planning.php';

beforeEach(fn () => plSetUp());

it('sums the realised minutes up to the end of a month, closed months only when asked', function () {
    $session = plSession('2027-01-01', '2027-03-31');
    $module = plModule($session);
    $lea = l2Enrol(l2Dossier(), $session, makePerson('Durand'));
    foreach (['2027-01-12', '2027-02-09', '2027-03-09'] as $day) {
        app(Attendances::class)->record(plSeance($module, $day, '09:00', '12:00'), $lea->id, 'present', null, null);
    }
    app(Closures::class)->close($session->refresh(), '2027-01');

    expect(RealisedHours::cumulativeUntil([$lea->id], '2027-02', false))->toBe([$lea->id => 360])
        ->and(RealisedHours::cumulativeUntil([$lea->id], '2027-02', true))->toBe([$lea->id => 180])
        ->and(RealisedHours::cumulativeUntil([$lea->id], '2027-03', false))->toBe([$lea->id => 540])
        ->and(RealisedHours::cumulativeUntil([], '2027-03', false))->toBe([]);
});
