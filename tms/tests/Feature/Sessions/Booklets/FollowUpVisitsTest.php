<?php

use App\Exceptions\UserFacingHttpException;
use App\Modules\Core\Audit\AuditLog;
use App\Modules\Crm\People\Person;
use App\Modules\Sessions\Booklets\BookletAccess;
use App\Modules\Sessions\Booklets\FollowUpVisit;
use App\Modules\Sessions\Booklets\FollowUpVisits;
use App\Modules\Sessions\Dossiers\Dossier;
use App\Modules\Sessions\Enrolments\Enrolment;
use App\Modules\Sessions\Public\Paperwork;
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
 * @return array{0: Dossier, 1: Person}
 */
function fvApprentice(): array
{
    $dossier = l2Dossier();
    $person = Person::query()->create(['first_name' => 'Léa', 'last_name' => 'Durand']);
    l2Enrol($dossier, plSession('2026-09-01', '2026-10-31'), $person);
    fbContract($dossier, $person->id, '2026-09-01', '2027-08-31');

    return [$dossier, $person];
}

it('creates, lists, updates and softly deletes the company visits', function () {
    [$dossier, $person] = fvApprentice();
    $by = plManager();
    $trainer = plManager();

    $visit = FollowUpVisits::create($dossier->id, $person->id, ['visited_on' => '2026-10-02', 'points' => ' Bonne intégration '], $by);
    FollowUpVisits::create($dossier->id, $person->id, ['visited_on' => '2026-09-20', 'points' => 'Premier point', 'trainer_user_id' => $trainer->id], $by);

    expect(FollowUpVisits::list($dossier->id, $person->id))->toBe([
        ['id' => FollowUpVisit::query()->where('visited_on', '2026-09-20')->value('id'), 'visited_on' => '2026-09-20', 'points' => 'Premier point', 'trainer_user_id' => $trainer->id, 'trainer' => $trainer->name, 'signed' => false, 'tutor' => null, 'trainee' => null],
        ['id' => $visit->id, 'visited_on' => '2026-10-02', 'points' => 'Bonne intégration', 'trainer_user_id' => $by->id, 'trainer' => $by->name, 'signed' => false, 'tutor' => null, 'trainee' => null],
    ])->and($visit->created_by)->toBe($by->id);

    FollowUpVisits::update($dossier->id, $person->id, $visit->id, ['visited_on' => '2026-10-03', 'points' => 'Revu'], $trainer);
    expect($visit->fresh())->points->toBe('Revu')->updated_by->toBe($trainer->id)
        ->and($visit->fresh()->visited_on->toDateString())->toBe('2026-10-03');

    FollowUpVisits::delete($dossier->id, $person->id, $visit->id, $by);
    expect(array_column(FollowUpVisits::list($dossier->id, $person->id), 'points'))->toBe(['Premier point'])
        ->and(FollowUpVisit::withTrashed()->find($visit->id)->deleted_at)->not->toBeNull();

    // The points are personal: never in clear in the journal.
    $logged = AuditLog::query()->where('auditable_id', $visit->id)->get()->pluck('new_values')->toJson();
    expect($logged)->not->toContain('Revu')->not->toContain('intégration');
});

it('refuses a visit to come, too long, with an unknown trainer, or of another parcours', function () {
    [$dossier, $person] = fvApprentice();
    $by = plManager();

    foreach ([
        ['visited_on' => '2026-10-16', 'points' => 'x'],
        ['visited_on' => '2026-10-01', 'points' => str_repeat('a', 3001)],
        ['visited_on' => '2026-10-01', 'points' => ''],
        ['visited_on' => '01/10/2026', 'points' => 'x'],
        ['visited_on' => '2026-10-01', 'points' => 'x', 'trainer_user_id' => (string) Str::uuid()],
    ] as $data) {
        expect(fn () => FollowUpVisits::create($dossier->id, $person->id, $data, $by))->toThrow(ValidationException::class);
    }
    $visit = FollowUpVisits::create($dossier->id, $person->id, ['visited_on' => '2026-10-15', 'points' => 'x'], $by);
    $other = Person::query()->create(['first_name' => 'Paul', 'last_name' => 'Martin']);

    expect(fn () => FollowUpVisits::update($dossier->id, $other->id, $visit->id, ['visited_on' => '2026-10-15', 'points' => 'y'], $by))
        ->toThrow(UserFacingHttpException::class)
        ->and(fn () => FollowUpVisits::delete($dossier->id, $other->id, $visit->id, $by))
        ->toThrow(UserFacingHttpException::class)
        ->and(FollowUpVisit::query()->count())->toBe(1);
});

it('keeps a parcours reachable by a visit alone', function () {
    [$dossier, $person] = fvApprentice();
    Enrolment::query()->where('dossier_id', $dossier->id)->update(['status' => 'cancelled']);
    // The contract alone opens the booklet: gone here.
    Paperwork::registerAlternanceParcours(fn () => Dossier::query()->select('id as dossier_id')->selectRaw('null::uuid as person_id')->whereRaw('false')->toBase());
    expect(BookletAccess::allows(admin(), $dossier->id, $person->id))->toBeFalse();

    $visit = FollowUpVisits::create($dossier->id, $person->id, ['visited_on' => '2026-10-01', 'points' => 'Vu'], plManager());
    expect(BookletAccess::allows(admin(), $dossier->id, $person->id))->toBeTrue();

    $visit->delete();
    expect(BookletAccess::allows(admin(), $dossier->id, $person->id))->toBeFalse();
});
