<?php

use App\Modules\Core\Automation\AutomationSettings;
use App\Modules\Core\Automation\DailyAutomations;
use App\Modules\Core\Todo\TodoSources;
use App\Modules\Crm\Organisations\Organisation;
use App\Modules\Crm\People\Person;
use App\Modules\Sessions\Booklets\FollowUpLink;
use App\Modules\Sessions\Booklets\FollowUpLinks;
use App\Modules\Sessions\Booklets\FollowUpPage;
use App\Modules\Sessions\Booklets\PlacementAutomation;
use App\Modules\Sessions\Booklets\PlacementPages;
use App\Modules\Sessions\Booklets\SendFollowUpLink;
use App\Modules\Sessions\Dossiers\Dossier;
use App\Modules\Sessions\Enrolments\Enrolment;
use App\Modules\Sessions\Planning\PlacementPeriod;
use App\Modules\Sessions\Planning\PlacementPeriods;
use App\Modules\Sessions\Sessions\TrainingSession;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

require_once __DIR__.'/../Support/lot2a.php';
require_once __DIR__.'/../Support/planning.php';
require_once __DIR__.'/../Support/booklets.php';

beforeEach(function () {
    plSetUp();
    Queue::fake();
});

afterEach(fn () => CarbonImmutable::setTestNow());

function paAt(string $when): CarbonImmutable
{
    $now = CarbonImmutable::parse($when, 'Europe/Paris');
    CarbonImmutable::setTestNow($now);

    return $now;
}

/**
 * A placement from 21 to 25 September 2026 at the Brasserie du Port, Paul
 * Martin tutor; one trainee per entry of $trainees (first name => own dates
 * or null, e-mail).
 *
 * @param  array<string, array{0: ?array{0: string, 1: string}, 1?: ?string}>  $trainees
 * @return array{0: PlacementPeriod, 1: array<string, array{0: Dossier, 1: Person}>, 2: TrainingSession}
 */
function paPlacement(array $trainees, bool $tutor = true): array
{
    $session = plSession('2026-09-01', '2026-09-30');
    $period = PlacementPeriods::save($session, ['starts_on' => '2026-09-21', 'ends_on' => '2026-09-25', 'label' => 'Stage en salle']);
    $host = Organisation::query()->create(['name' => 'Brasserie du Port']);
    $tutorPerson = $tutor ? Person::query()->create(['first_name' => 'Paul', 'last_name' => 'Martin', 'email' => 'paul.martin@example.test']) : null;
    $out = [];
    foreach ($trainees as $firstName => $spec) {
        $dossier = l2Dossier();
        $email = array_key_exists(1, $spec) ? $spec[1] : Str::lower(Str::ascii($firstName)).'@example.test';
        $person = Person::query()->create(['first_name' => $firstName, 'last_name' => 'Durand', 'email' => $email]);
        $enrolment = l2Enrol($dossier, $session, $person);
        PlacementPeriods::setHost($period, $enrolment, [
            'organisation_id' => $host->id,
            'tutor_person_id' => $tutorPerson?->id,
            'starts_on' => $spec[0][0] ?? null,
            'ends_on' => $spec[0][1] ?? null,
        ]);
        $out[$firstName] = [$dossier, $person];
    }

    return [$period, $out, $session];
}

function paLinks(Person $person, string $signer = 'trainee'): int
{
    return FollowUpLink::query()->where('person_id', $person->id)->where('signer', $signer)->count();
}

it('sends nothing while the setting is off (default)', function () {
    [, $trainees] = paPlacement(['Léa' => [null]]);
    expect(AutomationSettings::placementBooklet())->toBeFalse()
        ->and(app(PlacementAutomation::class)->runLastDay(paAt('2026-09-25 13:30')))->toBe(0)
        ->and(app(PlacementAutomation::class)->run(paAt('2026-09-26 07:15')))->toBe(0)
        ->and(paLinks($trainees['Léa'][1]))->toBe(0);
    Queue::assertNotPushed(SendFollowUpLink::class);
});

it('sends the trainee\'s link on his own last day at 13:30, once', function () {
    AutomationSettings::save(['placement_booklet' => true]);
    [, $trainees] = paPlacement(['Léa' => [['2026-09-21', '2026-09-23']], 'Hugo' => [null]]);

    expect(app(PlacementAutomation::class)->runLastDay(paAt('2026-09-22 13:30')))->toBe(0)
        ->and(app(PlacementAutomation::class)->runLastDay(paAt('2026-09-23 13:30')))->toBe(1)
        ->and(paLinks($trainees['Léa'][1]))->toBe(1)
        ->and(paLinks($trainees['Hugo'][1]))->toBe(0);
    // Second pass the same day, then the common last day: Léa never twice, Hugo now.
    expect(app(PlacementAutomation::class)->runLastDay(paAt('2026-09-23 13:30')))->toBe(0)
        ->and(app(PlacementAutomation::class)->runLastDay(paAt('2026-09-25 13:30')))->toBe(1)
        ->and(paLinks($trainees['Léa'][1]))->toBe(1)
        ->and(paLinks($trainees['Hugo'][1]))->toBe(1);
    Queue::assertPushed(SendFollowUpLink::class, 2);
});

it('catches up a missed pass, never a page already signed or with an open link', function () {
    AutomationSettings::save(['placement_booklet' => true]);
    [$period, $trainees] = paPlacement(['Léa' => [null], 'Hugo' => [null], 'Inès' => [null]]);
    // Hugo signed on paper, Inès already has her link.
    FollowUpPage::query()->create(['dossier_id' => $trainees['Hugo'][0]->id, 'person_id' => $trainees['Hugo'][1]->id,
        'part' => FollowUpPage::PLACEMENT, 'placement_period_id' => $period->id, 'trainee_paper' => true]);
    paAt('2026-09-25 10:00');
    $ines = PlacementPages::page($period->id, $trainees['Inès'][0]->id, $trainees['Inès'][1]->id);
    app(FollowUpLinks::class)->send($ines, 'trainee', null);

    expect(app(PlacementAutomation::class)->runLastDay(paAt('2026-09-28 13:30')))->toBe(1)
        ->and(paLinks($trainees['Léa'][1]))->toBe(1)
        ->and(paLinks($trainees['Hugo'][1]))->toBe(0)
        ->and(paLinks($trainees['Inès'][1]))->toBe(1)
        // Beyond 30 days: nothing more.
        ->and(app(PlacementAutomation::class)->runLastDay(paAt('2026-10-27 13:30')))->toBe(0);
});

it('sends nothing to an apprentice, and tries again a trainee without e-mail', function () {
    AutomationSettings::save(['placement_booklet' => true]);
    [, $trainees] = paPlacement(['Léa' => [null], 'Hugo' => [null, null]]);
    fbAlternance($trainees['Léa'][0], $trainees['Léa'][1]->id);

    expect(app(PlacementAutomation::class)->runLastDay(paAt('2026-09-25 13:30')))->toBe(0)
        ->and(FollowUpLink::query()->count())->toBe(0);

    $trainees['Hugo'][1]->forceFill(['email' => 'hugo@example.test'])->save();
    expect(app(PlacementAutomation::class)->runLastDay(paAt('2026-09-26 13:30')))->toBe(1)
        ->and(paLinks($trainees['Hugo'][1]))->toBe(1);
});

it('reminds at J+7 and J+14 with a new link, from the daily automations', function () {
    AutomationSettings::save(['placement_booklet' => true]);
    [, $trainees] = paPlacement(['Léa' => [null]]);
    app(PlacementAutomation::class)->runLastDay(paAt('2026-09-25 13:30'));
    $first = FollowUpLink::query()->sole();

    expect(app(PlacementAutomation::class)->run(paAt('2026-10-01 07:15')))->toBe(0)
        ->and(DailyAutomations::runAll(paAt('2026-10-02 07:15'))['placement_booklet'] ?? null)->toBe(1)
        ->and($first->refresh()->closed_at)->not->toBeNull()
        ->and(FollowUpLink::query()->whereNull('closed_at')->count())->toBe(1)
        ->and(app(PlacementAutomation::class)->run(paAt('2026-10-03 07:15')))->toBe(0)
        ->and(app(PlacementAutomation::class)->run(paAt('2026-10-09 07:15')))->toBe(1)
        ->and(app(PlacementAutomation::class)->run(paAt('2026-10-20 07:15')))->toBe(0)
        ->and(paLinks($trainees['Léa'][1]))->toBe(3);
});

it('counts in « À traiter » the placements without tutor and without the trainee\'s e-mail', function () {
    paAt('2026-09-20 10:00');
    paPlacement(['Léa' => [null], 'Hugo' => [null, null]], tutor: false);
    $rows = collect(TodoSources::for(admin(true)))->keyBy('key');

    expect($rows['sessions.placement_no_tutor']['count'])->toBe(2)
        ->and($rows['sessions.placement_no_tutor']['url'])->toBe('/livrets?partie=placement')
        ->and($rows['sessions.placement_no_trainee_email']['count'])->toBe(1);

    // A placement far away is not to deal with yet.
    paAt('2026-09-01 10:00');
    expect(collect(TodoSources::for(admin(true)))->keyBy('key')['sessions.placement_no_tutor']['count'])->toBe(0);
});

it('reminds the current tutor only, counting from the first link sent to him', function () {
    AutomationSettings::save(['placement_booklet' => true]);
    [$period, $trainees] = paPlacement(['Léa' => [null]]);
    [$dossier, $person] = $trainees['Léa'];
    paAt('2026-09-25 10:00');
    $page = PlacementPages::page($period->id, $dossier->id, $person->id);
    $page->forceFill(['trainee_paper' => true])->save();
    app(FollowUpLinks::class)->send($page, 'tutor', null);

    // The tutor changes: the former tutor's open link is dead, nobody is reminded.
    $anne = Person::query()->create(['first_name' => 'Anne', 'last_name' => 'Bernard', 'email' => 'anne@example.test']);
    $enrolment = Enrolment::query()->where('dossier_id', $dossier->id)->sole();
    PlacementPeriods::setHost($period, $enrolment, ['tutor_person_id' => $anne->id]);
    expect(app(PlacementAutomation::class)->run(paAt('2026-10-02 07:15')))->toBe(0);

    // The new tutor's first link: J+7 from it.
    app(FollowUpLinks::class)->send($page->refresh(), 'tutor', null);
    expect(app(PlacementAutomation::class)->run(paAt('2026-10-08 07:15')))->toBe(0)
        ->and(app(PlacementAutomation::class)->run(paAt('2026-10-09 07:15')))->toBe(1)
        ->and(paLinks($anne, 'tutor'))->toBe(2);
});

it('leaves anonymised or trashed trainees out of « À traiter »', function () {
    paAt('2026-09-20 10:00');
    [, $trainees] = paPlacement(['Léa' => [null], 'Hugo' => [null, null]], tutor: false);
    $trainees['Hugo'][1]->forceFill(['anonymised_at' => now()])->save();
    $rows = collect(TodoSources::for(admin(true)))->keyBy('key');
    expect($rows['sessions.placement_no_tutor']['count'])->toBe(1)
        ->and($rows['sessions.placement_no_trainee_email']['count'])->toBe(0);

    $trainees['Léa'][1]->delete();
    expect(collect(TodoSources::for(admin(true)))->keyBy('key')['sessions.placement_no_tutor']['count'])->toBe(0);
});

it('gives the claim back after an unexpected error while sending, so the next pass sends the link', function () {
    AutomationSettings::save(['placement_booklet' => true]);
    [, $trainees] = paPlacement(['Hugo' => [null]]);
    $fail = true;
    FollowUpLink::creating(function () use (&$fail): void {
        if ($fail) {
            throw new RuntimeException('Panne imprévue');
        }
    });

    expect(app(PlacementAutomation::class)->runLastDay(paAt('2026-09-25 13:30')))->toBe(0)
        ->and(DB::table('automation_sends')->count())->toBe(0);
    $fail = false;
    expect(app(PlacementAutomation::class)->runLastDay(paAt('2026-09-26 13:30')))->toBe(1)
        ->and(paLinks($trainees['Hugo'][1]))->toBe(1);
});
