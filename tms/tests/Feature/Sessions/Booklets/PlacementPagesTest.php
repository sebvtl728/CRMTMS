<?php

use App\Exceptions\UserFacingHttpException;
use App\Modules\Crm\Organisations\Organisation;
use App\Modules\Crm\People\Person;
use App\Modules\Sessions\Booklets\BookletProfile;
use App\Modules\Sessions\Booklets\FollowUpPage;
use App\Modules\Sessions\Booklets\PlacementPages;
use App\Modules\Sessions\Dossiers\Dossier;
use App\Modules\Sessions\Enrolments\Enrolment;
use App\Modules\Sessions\Enrolments\EnrolmentStatus;
use App\Modules\Sessions\Planning\PlacementPeriod;
use App\Modules\Sessions\Planning\PlacementPeriods;
use App\Modules\Sessions\Sessions\TrainingSession;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

require_once __DIR__.'/../Support/lot2a.php';
require_once __DIR__.'/../Support/planning.php';
require_once __DIR__.'/../Support/booklets.php';

beforeEach(function () {
    plSetUp();
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-09-23 10:00', 'Europe/Paris'));
});

afterEach(fn () => CarbonImmutable::setTestNow());

/**
 * A trainee of a session of September 2026 with two placement periods.
 *
 * @return array{0: Dossier, 1: Person, 2: Enrolment, 3: PlacementPeriod, 4: PlacementPeriod, 5: TrainingSession}
 */
function ppTrainee(): array
{
    $session = plSession('2026-09-01', '2026-09-30');
    $dossier = l2Dossier();
    $person = Person::query()->create(['first_name' => 'Léa', 'last_name' => 'Durand']);
    $enrolment = l2Enrol($dossier, $session, $person);
    $second = PlacementPeriods::save($session, ['starts_on' => '2026-09-21', 'ends_on' => '2026-09-25', 'label' => 'Stage 2']);
    $first = PlacementPeriods::save($session, ['starts_on' => '2026-09-07', 'ends_on' => '2026-09-11', 'label' => 'Stage 1']);

    return [$dossier, $person, $enrolment, $first, $second, $session];
}

it('lists one placement page per period, sorted, with the trainee\'s own dates, host and tutor', function () {
    [$dossier, $person, $enrolment, $first, $second] = ppTrainee();
    $host = Organisation::query()->create(['name' => 'Brasserie du Port']);
    $tutor = Person::query()->create(['first_name' => 'Paul', 'last_name' => 'Martin', 'email' => 'paul@exemple.fr']);
    PlacementPeriods::setHost($second, $enrolment, ['organisation_id' => $host->id, 'tutor_person_id' => $tutor->id, 'starts_on' => '2026-09-28', 'ends_on' => '2026-09-30']);

    expect(BookletProfile::of($dossier->id, $person->id)['placement'])->toBeTrue();
    $pages = PlacementPages::of($dossier->id, $person->id);
    expect($pages)->toHaveCount(2)
        ->and($pages[0]['period_id'])->toBe($first->id)
        ->and($pages[0]['label'])->toBe('Stage 1')
        ->and($pages[0]['from'])->toBe('2026-09-07')
        ->and($pages[0]['to'])->toBe('2026-09-11')
        ->and($pages[0]['host'])->toBeNull()
        ->and($pages[0]['tutor'])->toBeNull()
        ->and($pages[0]['enrolment_id'])->toBe($enrolment->id)
        ->and($pages[0]['page'])->toBeNull()
        ->and($pages[0]['state'])->toBe('open')
        ->and($pages[1]['period_id'])->toBe($second->id)
        ->and($pages[1]['from'])->toBe('2026-09-28')
        ->and($pages[1]['to'])->toBe('2026-09-30')
        ->and($pages[1]['host'])->toBe('Brasserie du Port')
        ->and($pages[1]['tutor'])->toBe(['id' => $tutor->id, 'label' => 'Paul Martin', 'email' => true])
        ->and($pages[1]['state'])->toBe('upcoming');
});

it('creates the empty page once, marks the signatures on paper and gives the states', function () {
    [$dossier, $person, , $first] = ppTrainee();
    $page = PlacementPages::page($first->id, $dossier->id, $person->id);
    expect($page->part)->toBe(FollowUpPage::PLACEMENT)->and($page->placement_period_id)->toBe($first->id)->and($page->hasContent())->toBeFalse()
        ->and(PlacementPages::page($first->id, $dossier->id, $person->id)->id)->toBe($page->id)
        ->and(FollowUpPage::query()->count())->toBe(1);

    $admin = admin(true);
    PlacementPages::markPaper($page, 'trainee', $admin);
    expect(PlacementPages::of($dossier->id, $person->id)[0]['state'])->toBe('trainee_signed');
    PlacementPages::markPaper($page->refresh(), 'tutor', $admin);
    expect(PlacementPages::of($dossier->id, $person->id)[0]['state'])->toBe('signed')
        ->and($page->refresh()->trainee_paper)->toBeTrue()->and($page->tutor_paper)->toBeTrue();

    $page->forceFill(['tutor_paper' => false, 'tutor_signed_at' => now()])->save();
    expect(fn () => PlacementPages::markPaper($page->refresh(), 'tutor', $admin))->toThrow(UserFacingHttpException::class, 'Cette page est déjà signée.');
    expect(fn () => PlacementPages::markPaper($page, 'boss', $admin))->toThrow(UserFacingHttpException::class);
});

it('gives no placement booklet to an apprentice', function () {
    [$dossier, $person, , $first] = ppTrainee();
    fbAlternance($dossier, $person->id);

    expect(BookletProfile::of($dossier->id, $person->id)['placement'])->toBeFalse()
        ->and(PlacementPages::of($dossier->id, $person->id))->toBe([])
        ->and(fn () => PlacementPages::page($first->id, $dossier->id, $person->id))->toThrow(UserFacingHttpException::class, 'Pas de livret de stage pour un alternant.');
});

it('has no placement part without a period, nor for a cancelled enrolment', function () {
    $session = plSession('2026-09-01', '2026-09-30');
    $dossier = l2Dossier();
    $person = Person::query()->create(['last_name' => 'Durand']);
    $enrolment = l2Enrol($dossier, $session, $person);
    expect(BookletProfile::of($dossier->id, $person->id)['placement'])->toBeFalse();

    $period = PlacementPeriods::save($session, ['starts_on' => '2026-09-07', 'ends_on' => '2026-09-11', 'label' => 'Stage']);
    expect(BookletProfile::of($dossier->id, $person->id)['placement'])->toBeTrue();
    $enrolment->forceFill(['status' => EnrolmentStatus::Cancelled])->save();
    expect(BookletProfile::of($dossier->id, $person->id)['placement'])->toBeFalse()
        ->and(PlacementPages::of($dossier->id, $person->id))->toBe([])
        ->and(fn () => PlacementPages::page($period->id, $dossier->id, $person->id))->toThrow(UserFacingHttpException::class);
});

it('keeps listing a period whose page is typed after the enrolment is cancelled', function () {
    [$dossier, $person, $enrolment, $first] = ppTrainee();
    PlacementPages::page($first->id, $dossier->id, $person->id)->forceFill(['entries' => ['activities' => 'Service en salle']])->save();
    $enrolment->forceFill(['status' => EnrolmentStatus::Cancelled])->save();

    $pages = PlacementPages::of($dossier->id, $person->id);
    expect($pages)->toHaveCount(1)
        ->and($pages[0]['period_id'])->toBe($first->id)
        ->and($pages[0]['page']?->entries)->toBe(['activities' => 'Service en salle'])
        ->and($pages[0]['enrolment_id'])->toBe($enrolment->id)
        ->and(PlacementPages::page($first->id, $dossier->id, $person->id)->entries)->toBe(['activities' => 'Service en salle']);
});

it('computes the placement profile of many parcours in a fixed number of queries', function () {
    [$dossier, $person] = ppTrainee();
    $other = Person::query()->create(['last_name' => 'Petit']);
    $pairs = [['dossier_id' => $dossier->id, 'person_id' => $person->id], ['dossier_id' => $dossier->id, 'person_id' => $other->id]];
    $profiles = BookletProfile::forMany($pairs);

    expect($profiles[BookletProfile::key($dossier->id, $person->id)]['placement'])->toBeTrue()
        ->and($profiles[BookletProfile::key($dossier->id, $other->id)]['placement'])->toBeFalse();

    $count = function (array $pairs): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        BookletProfile::forMany($pairs);
        $n = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $n;
    };
    $one = $count([$pairs[0]]);
    foreach (range(1, 3) as $i) {
        [$d, $p] = ppTrainee();
        $pairs[] = ['dossier_id' => $d->id, 'person_id' => $p->id];
    }
    expect($count($pairs))->toBe($one);
});

it('cleans the activities and the appreciation (5 000 characters at most)', function () {
    expect(PlacementPages::cleanText('  Service  ', 'activities'))->toBe('Service')
        ->and(PlacementPages::cleanText('', 'activities'))->toBeNull()
        ->and(PlacementPages::cleanText(null, 'appreciation'))->toBeNull()
        ->and(fn () => PlacementPages::cleanText(str_repeat('a', 5001), 'activities'))->toThrow(ValidationException::class)
        ->and(fn () => PlacementPages::cleanText(['x'], 'activities'))->toThrow(ValidationException::class);
});

it('locks the placement period while opening its page, and 404s when it is gone', function () {
    [$dossier, $person, , $first] = ppTrainee();
    DB::enableQueryLog();
    PlacementPages::page($first->id, $dossier->id, $person->id);
    $sql = collect(DB::getQueryLog())->pluck('query')->implode("\n");
    DB::disableQueryLog();
    expect($sql)->toMatch('/from "placement_periods" where "placement_periods"\."id" = \? .*for update/');

    $first->delete();
    expect(fn () => PlacementPages::page($first->id, $dossier->id, $person->id))->toThrow(UserFacingHttpException::class, 'Stage introuvable.');
});
