<?php

use App\Exceptions\UserFacingHttpException;
use App\Modules\Catalogue\Training;
use App\Modules\Crm\People\Person;
use App\Modules\Sessions\Booklets\BookletProfile;
use App\Modules\Sessions\Booklets\CentrePages;
use App\Modules\Sessions\Dossiers\Dossier;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

require_once __DIR__.'/../Support/lot2a.php';
require_once __DIR__.'/../Support/planning.php';
require_once __DIR__.'/../Support/booklets.php';

beforeEach(function () {
    plSetUp();
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-10-15 10:00', 'Europe/Paris'));
});

afterEach(fn () => CarbonImmutable::setTestNow());

/**
 * A trainee enrolled in two sessions of one dossier (séances in September, then October + a future one).
 *
 * @return array{0: Dossier, 1: Person, 2: Training}
 */
function cpTrainee(bool $booklet = true): array
{
    $training = l2Training();
    $training->forceFill(['follow_up_booklet' => $booklet])->save();
    $dossier = l2Dossier(null, $training);
    $person = Person::query()->create(['first_name' => 'Léa', 'last_name' => 'Durand']);

    $one = plSession('2026-09-01', '2026-09-30');
    plSeance(plModule($one), '2026-09-10', '09:00', '12:00');
    plSeance(plModule($one), '2026-09-11', '09:00', '10:00');
    l2Enrol($dossier, $one, $person);

    $two = plSession('2026-10-01', '2026-11-30');
    plSeance(plModule($two), '2026-10-05', '09:00', '11:00');
    plSeance(plModule($two), '2026-11-05', '09:00', '11:00');
    $second = l2Enrol($dossier, $two, $person);
    // plModule switches the mode once per session: the second session reuses the first dossier line.

    return [$dossier, $person, $training];
}

it('lists one page per month with the minutes of all the live enrolments of the dossier', function () {
    [$dossier, $person] = cpTrainee();

    $months = CentrePages::months($dossier->id, $person->id);

    expect(array_column($months, 'month'))->toBe(['2026-10', '2026-09'])
        ->and(array_column($months, 'minutes'))->toBe([120, 240])
        ->and($months[1]['label'])->toBe('Septembre 2026')
        ->and($months[1]['page'])->toBe(['observations' => ['w1' => null, 'w2' => null, 'w3' => null, 'w45' => null], 'visa' => null])
        ->and(array_column(CentrePages::months($dossier->id, $person->id, whole: true), 'month'))->toBe(['2026-09', '2026-10', '2026-11']);
});

it('opens the centre profile from the training switch and the alternance from Paperwork', function () {
    [$dossier, $person] = cpTrainee();
    expect(BookletProfile::of($dossier->id, $person->id))->toBe(['centre' => true, 'company' => false, 'placement' => false]);

    [$other, $p2] = cpTrainee(false);
    expect(BookletProfile::of($other->id, $p2->id)['centre'])->toBeFalse()
        ->and(BookletProfile::of($other->id, (string) Str::uuid()))->toBe(['centre' => false, 'company' => false, 'placement' => false]);

    fbAlternance($dossier, $person->id);
    expect(BookletProfile::of($dossier->id, $person->id)['company'])->toBeTrue();
});

it('gives the company part to the apprentice of the contract only, not to another trainee of the dossier', function () {
    [$dossier, $apprentice] = cpTrainee();
    $other = Person::query()->create(['first_name' => 'Paul', 'last_name' => 'Martin']);
    l2Enrol($dossier, plSession('2026-09-01', '2026-09-30'), $other);
    fbAlternance($dossier, $apprentice->id);

    $profiles = BookletProfile::forMany([
        ['dossier_id' => $dossier->id, 'person_id' => $apprentice->id],
        ['dossier_id' => $dossier->id, 'person_id' => $other->id],
    ]);
    expect($profiles[BookletProfile::key($dossier->id, $apprentice->id)]['company'])->toBeTrue()
        ->and($profiles[BookletProfile::key($dossier->id, $other->id)]['company'])->toBeFalse()
        ->and(BookletProfile::of($dossier->id, $other->id)['company'])->toBeFalse();
});

it('saves the observations, freezes them with the visa and reopens them without it', function () {
    [$dossier, $person] = cpTrainee();
    $trainer = plManager();

    CentrePages::saveObservations($dossier->id, $person->id, '2026-09', ['w1' => ' Bonne mise en place ', 'w2' => ''], $trainer);
    CentrePages::visa($dossier->id, $person->id, '2026-09', $trainer);

    $page = CentrePages::months($dossier->id, $person->id)[1]['page'];
    expect($page['observations'])->toBe(['w1' => 'Bonne mise en place', 'w2' => null, 'w3' => null, 'w45' => null])
        ->and($page['visa'])->toBe(['by' => $trainer->name, 'at' => '15/10/2026'])
        ->and(fn () => CentrePages::saveObservations($dossier->id, $person->id, '2026-09', ['w1' => 'autre'], $trainer))
        ->toThrow(UserFacingHttpException::class);

    CentrePages::unvisa($dossier->id, $person->id, '2026-09', $trainer);
    CentrePages::saveObservations($dossier->id, $person->id, '2026-09', ['w1' => 'autre'], $trainer);
    expect(CentrePages::months($dossier->id, $person->id)[1]['page']['visa'])->toBeNull();
});

it('refuses a month out of the list, a future month and a bad text', function () {
    [$dossier, $person] = cpTrainee();
    $trainer = plManager();
    foreach (['2026-08', '2026-11', '2026-13', 'x'] as $month) {
        expect(fn () => CentrePages::saveObservations($dossier->id, $person->id, $month, ['w1' => 'x'], $trainer))->toThrow(ValidationException::class);
    }
    expect(fn () => CentrePages::visa($dossier->id, $person->id, '2026-11', $trainer))->toThrow(ValidationException::class)
        ->and(fn () => CentrePages::saveObservations($dossier->id, $person->id, '2026-09', ['w1' => str_repeat('a', 2001)], $trainer))->toThrow(ValidationException::class)
        ->and(fn () => CentrePages::saveObservations($dossier->id, $person->id, '2026-09', ['w1' => ['a']], $trainer))->toThrow(ValidationException::class);
});

it('keeps a month with a saved page listed once the training is unchecked, and opens no new month', function () {
    [$dossier, $person, $training] = cpTrainee();
    $trainer = plManager();
    CentrePages::saveObservations($dossier->id, $person->id, '2026-09', ['w1' => 'Vu'], $trainer);
    CentrePages::visa($dossier->id, $person->id, '2026-09', $trainer);

    $training->forceFill(['follow_up_booklet' => false])->save();

    $months = CentrePages::months($dossier->id, $person->id);
    expect(array_column($months, 'month'))->toBe(['2026-09'])
        ->and($months[0]['minutes'])->toBe(0)
        ->and($months[0]['page']['visa']['by'])->toBe($trainer->name)
        ->and(fn () => CentrePages::saveObservations($dossier->id, $person->id, '2026-10', ['w1' => 'x'], $trainer))->toThrow(ValidationException::class);
});
