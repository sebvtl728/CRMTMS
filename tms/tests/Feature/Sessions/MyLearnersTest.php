<?php

use App\Modules\Core\Access\AccessScope;
use App\Modules\Core\Access\Role;
use App\Modules\Sessions\Enrolments\Enrolment;
use App\Modules\Sessions\Permissions;
use App\Modules\Sessions\Planning\EnrolmentAdjustment;
use App\Modules\Sessions\Planning\Seance;
use App\Modules\Sessions\Planning\Seances;
use App\Modules\Sessions\Public\RealisedHours;
use App\Modules\Sessions\Sessions\TrainingSession;
use App\Modules\Sessions\Trainers\MyLearners;
use App\Modules\Sessions\Trainers\Trainer;
use App\Modules\Sessions\Trainers\Trainers;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

require_once __DIR__.'/Support/lot2a.php';
require_once __DIR__.'/Support/planning.php';
require_once __DIR__.'/Support/attendance.php';
require_once __DIR__.'/Support/signing.php';

beforeEach(function () {
    plSetUp();
    sgNow('2026-09-15 12:00');
});

afterEach(fn () => CarbonImmutable::setTestNow());

/** A trainer user (role Formateur) and his trainer. */
function mlTrainer(): array
{
    $user = userWithRole(Role::Formateur);
    $trainer = Trainers::forUser($user) ?? Trainers::ensureForUser($user);
    assert($trainer !== null);

    return [$user, $trainer];
}

/** A session with one séance of the trainer on $date. */
function mlSession(Trainer $trainer, string $from, string $to, string $date, array $extra = [], string $start = '09:00', string $end = '12:00'): TrainingSession
{
    $session = plSession($from, $to);
    plSeance(plModule($session), $date, $start, $end, ['trainer_id' => $trainer->id, ...$extra]);

    return $session;
}

function mlEnrol(TrainingSession $session, string $last = 'Durand', string $first = 'Léa'): Enrolment
{
    return l2Enrol(l2Dossier(), $session, makePerson($last, ['first_name' => $first]));
}

it('opens an enrolment of a session where he teaches', function () {
    [$user, $trainer] = mlTrainer();
    $session = mlSession($trainer, '2026-09-01', '2026-09-30', '2026-09-20');
    $lea = mlEnrol($session);

    expect(MyLearners::trainerOf($user)?->id)->toBe($trainer->id)
        ->and(MyLearners::enrolment($user, $lea->id)?->id)->toBe($lea->id)
        ->and(MyLearners::enrolment($user, 'not-a-uuid'))->toBeNull();
});

it('refuses an enrolment when his only séance there is cancelled', function () {
    [$user, $trainer] = mlTrainer();
    $session = plSession();
    $seance = plSeance(plModule($session), '2026-09-20', '09:00', '12:00', ['trainer_id' => $trainer->id]);
    $lea = mlEnrol($session);
    app(Seances::class)->cancel($seance, 'Absence');

    expect(MyLearners::enrolment($user, $lea->id))->toBeNull();
});

it('refuses a cancelled or waitlisted enrolment', function () {
    [$user, $trainer] = mlTrainer();
    $session = mlSession($trainer, '2026-09-01', '2026-09-30', '2026-09-20');
    $a = mlEnrol($session, 'Durand');
    $b = mlEnrol($session, 'Petit');
    $a->forceFill(['status' => 'cancelled'])->save();
    $b->forceFill(['status' => 'waitlisted', 'waitlist_position' => 1])->save();

    expect(MyLearners::enrolment($user, $a->id))->toBeNull()
        ->and(MyLearners::enrolment($user, $b->id))->toBeNull();
});

it('refuses a user without a trainer or without the séances right', function () {
    $session = mlSession(plTrainer('Autre'), '2026-09-01', '2026-09-30', '2026-09-20');
    $lea = mlEnrol($session);
    $noTrainer = userWithRole(Role::Formateur);
    Trainer::query()->where('user_id', $noTrainer->id)->forceDelete();
    $noRight = l2User([Permissions::SESSIONS_VIEW => AccessScope::All]);
    Trainers::ensureForUser($noRight);

    expect(MyLearners::trainerOf($noTrainer))->toBeNull()
        ->and(MyLearners::enrolment($noTrainer, $lea->id))->toBeNull()
        ->and(MyLearners::trainerOf($noRight))->toBeNull()
        ->and(MyLearners::enrolment($noRight, $lea->id))->toBeNull()
        ->and(MyLearners::rows($noRight, 'current', null, 1))->toBe(['rows' => [], 'total' => 0]);
});

it('refuses a session in the trash', function () {
    [$user, $trainer] = mlTrainer();
    $session = mlSession($trainer, '2026-09-01', '2026-09-30', '2026-09-20');
    $lea = mlEnrol($session);
    $session->delete();

    expect(MyLearners::enrolment($user, $lea->id))->toBeNull()
        ->and(MyLearners::rows($user, 'current', null, 1)['total'])->toBe(0);
});

it('lists current, upcoming and recently ended learners', function () {
    [$user, $trainer] = mlTrainer();
    $current = mlEnrol(mlSession($trainer, '2026-09-01', '2026-09-30', '2026-09-20'), 'Courant');
    $upcoming = mlEnrol(mlSession($trainer, '2026-10-01', '2026-10-31', '2026-10-05'), 'Avenir');
    $ended = mlEnrol(mlSession($trainer, '2026-08-01', '2026-08-16', '2026-08-10'), 'Fini');
    mlEnrol(mlSession($trainer, '2026-05-01', '2026-05-20', '2026-05-10'), 'Ancien');

    $ids = fn (string $filter) => array_column(MyLearners::rows($user, $filter, null, 1)['rows'], 'enrolment_id');

    expect($ids('current'))->toBe([$current->id])
        ->and($ids('upcoming'))->toBe([$upcoming->id])
        ->and($ids('ended'))->toBe([$ended->id])
        ->and($ids('whatever'))->toBe([$current->id]);
    $row = MyLearners::rows($user, 'current', null, 1)['rows'][0];
    expect($row['suivi_href'])->toBe("/mes-apprenants/{$current->id}")
        ->and($row['booklet_href'])->toBeNull()
        ->and($row['hours'])->toHaveKeys(['realised_minutes', 'planned_minutes'])
        ->and($row['session']['starts_on'])->toBe('2026-09-01');
});

it('gives his next séance, not another trainer\'s', function () {
    [$user, $trainer] = mlTrainer();
    $other = plTrainer('Autre');
    $session = plSession();
    $module = plModule($session);
    plSeance($module, '2026-09-14', '09:00', '12:00', ['trainer_id' => $trainer->id]); // over
    plSeance($module, '2026-09-16', '09:00', '12:00', ['trainer_id' => $other->id]);
    plSeance($module, '2026-09-18', '09:00', '12:00', ['trainer_id' => $trainer->id]);
    mlEnrol($session);

    $row = MyLearners::rows($user, 'current', null, 1)['rows'][0];

    expect($row['next_seance'])->toBe(['date' => '2026-09-18', 'starts_at' => '09:00', 'ends_at' => '12:00']);
});

it('searches by trainee name ignoring accents', function () {
    [$user, $trainer] = mlTrainer();
    $session = mlSession($trainer, '2026-09-01', '2026-09-30', '2026-09-20');
    $helene = mlEnrol($session, 'Roux', 'Hélène');
    mlEnrol($session, 'Petit', 'Paul');

    expect(array_column(MyLearners::rows($user, 'current', 'helene', 1)['rows'], 'enrolment_id'))->toBe([$helene->id])
        ->and(MyLearners::rows($user, 'current', 'HÉLÈNE', 1)['total'])->toBe(1)
        ->and(MyLearners::rows($user, 'current', null, 1)['total'])->toBe(2);
});

it('sorts names ignoring accents', function () {
    [$user, $trainer] = mlTrainer();
    $session = mlSession($trainer, '2026-09-01', '2026-09-30', '2026-09-20');
    $zoe = mlEnrol($session, 'Zoé', 'Zoé');
    $emile = mlEnrol($session, 'Émile', 'Émile');
    $bob = mlEnrol($session, 'Bernard', 'Bob');

    expect(array_column(MyLearners::rows($user, 'current', null, 1)['rows'], 'enrolment_id'))->toBe([$bob->id, $emile->id, $zoe->id]);
});

it('flags a trainee who has not signed the half-day open today', function () {
    [$user, $trainer] = mlTrainer();
    $session = mlSession($trainer, '2026-09-01', '2026-09-30', '2026-09-15');
    $lea = mlEnrol($session, 'Durand');
    $paul = mlEnrol($session, 'Petit', 'Paul');
    $flags = fn () => collect(MyLearners::rows($user, 'current', null, 1)['rows'])->pluck('signature_missing', 'enrolment_id')->all();

    expect($flags())->toBe([$lea->id => false, $paul->id => false]); // nothing open

    $slot = sgOpen($session, '2026-09-15')['slot'];
    expect($flags())->toBe([$lea->id => true, $paul->id => true]);

    DB::table('attendance_signatures')->insert([
        'id' => (string) Str::uuid7(), 'tenant_id' => tenant()->id, 'slot_id' => $slot->id, 'enrolment_id' => $lea->id,
        'signed_at' => now(), 'drawing_path' => 'x/y.png', 'created_at' => now(), 'updated_at' => now(),
    ]);
    expect($flags())->toBe([$lea->id => false, $paul->id => true]);

    $slot->forceFill(['status' => 'closed'])->save();
    expect($flags())->toBe([$lea->id => false, $paul->id => false]);
});

it('does not flag a trainee added to a séance of another session on the half-day open in his own', function () {
    [$user, $trainer] = mlTrainer();
    $session = mlSession($trainer, '2026-09-01', '2026-09-30', '2026-09-15');
    $own = Seance::query()->where('training_session_id', $session->id)->firstOrFail();
    $lea = mlEnrol($session);
    $host = plSession('2026-09-01', '2026-09-30');
    $guest = plSeance(plModule($host), '2026-09-15', '09:00', '12:00');
    EnrolmentAdjustment::query()->create(['enrolment_id' => $lea->id, 'kind' => EnrolmentAdjustment::EXEMPT_SEANCE, 'seance_id' => $own->id]);
    EnrolmentAdjustment::query()->create(['enrolment_id' => $lea->id, 'kind' => EnrolmentAdjustment::ADDED_SEANCE, 'seance_id' => $guest->id]);
    sgOpen($session, '2026-09-15');

    expect(MyLearners::rows($user, 'current', null, 1)['rows'][0]['signature_missing'])->toBeFalse();
});

it('lists a page in a fixed number of queries', function () {
    [$user, $trainer] = mlTrainer();
    $session = mlSession($trainer, '2026-09-01', '2026-09-30', '2026-09-15');
    sgOpen($session, '2026-09-15');
    foreach (range(1, 3) as $i) {
        mlEnrol($session, "Nom{$i}");
    }
    $count = function () use ($user) {
        DB::flushQueryLog();
        DB::enableQueryLog();
        MyLearners::rows($user, 'current', null, 1);
        $n = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $n;
    };
    $count(); // warms the per-request caches (scopes, permissions)
    $few = $count();
    foreach (range(4, 12) as $i) {
        mlEnrol($session, "Nom{$i}");
    }

    expect($count())->toBe($few);
});

it('reads the hours of several enrolments like one at a time', function () {
    [, $trainer] = mlTrainer();
    $session = mlSession($trainer, '2026-09-01', '2026-09-30', '2026-09-20');
    $a = mlEnrol($session, 'Durand');
    $b = mlEnrol($session, 'Petit', 'Paul');

    $many = RealisedHours::forEnrolments([$a->id, $b->id, 'unknown']);

    expect(array_keys($many))->toEqualCanonicalizing([$a->id, $b->id])
        ->and($many[$a->id])->toBe(RealisedHours::forEnrolment($a->id));
});
