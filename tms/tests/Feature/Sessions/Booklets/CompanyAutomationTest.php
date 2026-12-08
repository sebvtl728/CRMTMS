<?php

use App\Modules\Catalogue\Competences;
use App\Modules\Core\Automation\AutomationSends;
use App\Modules\Core\Automation\AutomationSettings;
use App\Modules\Core\Automation\DailyAutomations;
use App\Modules\Crm\People\Person;
use App\Modules\Sessions\Booklets\CompanyAutomation;
use App\Modules\Sessions\Booklets\CompanyPages;
use App\Modules\Sessions\Booklets\FollowUpLink;
use App\Modules\Sessions\Booklets\FollowUpLinks;
use App\Modules\Sessions\Booklets\FollowUpPage;
use App\Modules\Sessions\Booklets\SendFollowUpLink;
use App\Modules\Sessions\Dossiers\Dossier;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

require_once __DIR__.'/../Support/lot2a.php';
require_once __DIR__.'/../Support/planning.php';
require_once __DIR__.'/../Support/booklets.php';

beforeEach(function () {
    plSetUp();
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-10-01 07:15', 'Europe/Paris'));
    AutomationSettings::save(['booklet' => true]);
    Queue::fake();
});

afterEach(fn () => CarbonImmutable::setTestNow());

/**
 * An apprentice with an e-mail, tutor Paul Martin, contract from
 * 01/09/2026 to 31/12/2026.
 *
 * @return array{0: Dossier, 1: Person, 2: Person}
 */
function caApprentice(?string $email = 'lea.durand@example.test'): array
{
    $training = l2Training();
    $training->forceFill(['follow_up_booklet' => true, 'competences' => Competences::parse("AT Préparer\nCP Mettre en place\n- Peser les produits\n")])->save();
    $dossier = l2Dossier(null, $training);
    $person = Person::query()->create(['first_name' => 'Léa', 'last_name' => 'Durand', 'email' => $email]);
    $session = plSession('2026-09-01', '2026-12-31');
    plSeance(plModule($session), '2026-09-10', '09:00', '12:00');
    l2Enrol($dossier, $session, $person);
    $tutor = Person::query()->create(['first_name' => 'Paul', 'last_name' => 'Martin', 'email' => 'paul.martin@example.test']);
    fbContract($dossier, $person->id, '2026-09-01', '2026-12-31', $tutor->id, $training->id);

    return [$dossier, $person, $tutor];
}

function caRun(string $day): int
{
    CarbonImmutable::setTestNow(CarbonImmutable::parse($day.' 07:15', 'Europe/Paris'));

    return app(CompanyAutomation::class)->run(CarbonImmutable::now('Europe/Paris')->startOfDay());
}

function caPage(Dossier $dossier, Person $person, string $month): FollowUpPage
{
    return FollowUpPage::query()->where('dossier_id', $dossier->id)->where('person_id', $person->id)
        ->where('part', FollowUpPage::COMPANY)->where('month', $month.'-01')->sole();
}

it('is the « booklet » automation of the morning, declared by the follow-up booklet', function () {
    [$dossier, $person] = caApprentice();

    expect(DailyAutomations::keys())->toContain('booklet');
    $done = DailyAutomations::runAll(CarbonImmutable::now('Europe/Paris')->startOfDay());
    expect($done['booklet'])->toBe(1)
        ->and(FollowUpLink::query()->sole()->follow_up_page_id)->toBe(caPage($dossier, $person, '2026-09')->id);
});

it('sends the link of the past month to the apprentice on the 1st, once, claimed under the company page', function () {
    [$dossier, $person] = caApprentice();

    expect(caRun('2026-10-01'))->toBe(1);
    $page = caPage($dossier, $person, '2026-09');
    $link = FollowUpLink::query()->sole();
    expect($link->follow_up_page_id)->toBe($page->id)
        ->and($link->signer)->toBe(FollowUpLink::TRAINEE)
        ->and($link->created_by)->toBeNull()
        ->and(AutomationSends::claim(AutomationSends::BOOKLET, $page->id, FollowUpLink::TRAINEE))->toBeFalse();
    Queue::assertPushed(SendFollowUpLink::class, 1);

    expect(caRun('2026-10-02'))->toBe(0)->and(FollowUpLink::query()->count())->toBe(1);
});

it('never sends a month already claimed (taken over from the apprenticeship booklet)', function () {
    [$dossier, $person] = caApprentice();
    $page = CompanyPages::page($dossier->id, $person->id, '2026-09');
    AutomationSends::claim(AutomationSends::BOOKLET, $page->id, FollowUpLink::TRAINEE);

    expect(caRun('2026-10-01'))->toBe(0)->and(FollowUpLink::query()->count())->toBe(0);
});

it('catches up later in the month, never for a part signed on paper, never outside the contract', function () {
    [$dossier, $person] = caApprentice();
    CompanyPages::markPaper($dossier->id, $person->id, '2026-09', FollowUpLink::TRAINEE, admin(true));

    expect(caRun('2026-10-03'))->toBe(0)
        ->and(caRun('2026-11-05'))->toBe(1)
        ->and(FollowUpLink::query()->sole()->follow_up_page_id)->toBe(caPage($dossier, $person, '2026-10')->id)
        // August is before the contract.
        ->and(caRun('2026-09-01'))->toBe(0);
});

it('does nothing when switched off, nor in the trash, and gives the claim back without e-mail', function () {
    [$dossier, $person] = caApprentice(null);
    AutomationSettings::save(['booklet' => false]);
    expect(caRun('2026-10-01'))->toBe(0);
    AutomationSettings::save(['booklet' => true]);

    expect(caRun('2026-10-01'))->toBe(0);
    $page = caPage($dossier, $person, '2026-09');
    expect(AutomationSends::claim(AutomationSends::BOOKLET, $page->id, FollowUpLink::TRAINEE))->toBeTrue();
    AutomationSends::release(AutomationSends::BOOKLET, $page->id, FollowUpLink::TRAINEE);

    $person->update(['email' => 'lea.durand@example.test']);
    $dossier->delete();
    expect(caRun('2026-10-02'))->toBe(0);
    $dossier->restore();
    expect(caRun('2026-10-03'))->toBe(1);
});

it('reminds the signer at J+7 and J+14 with a new link, once each', function () {
    caApprentice();
    caRun('2026-10-01');
    $first = FollowUpLink::query()->sole();

    expect(caRun('2026-10-07'))->toBe(0)
        ->and(caRun('2026-10-08'))->toBe(1)
        ->and($first->fresh()->closed_at)->not->toBeNull()
        ->and(FollowUpLink::query()->whereNull('closed_at')->count())->toBe(1)
        ->and(caRun('2026-10-09'))->toBe(0)
        ->and(caRun('2026-10-15'))->toBe(1)
        ->and(caRun('2026-10-22'))->toBe(0);
});

it('sends one reminder when catching up both, none once signed, none to a former tutor', function () {
    [$dossier, $person, $tutor] = caApprentice();
    caRun('2026-10-01');
    expect(caRun('2026-10-20'))->toBe(1)->and(caRun('2026-10-21'))->toBe(0);

    // The tutor's link of October: signed by the apprentice meanwhile, then the tutor changes.
    $page = CompanyPages::page($dossier->id, $person->id, '2026-10');
    app(FollowUpLinks::class)->send($page, FollowUpLink::TUTOR, admin(true));
    $page->forceFill(['trainee_signed_at' => now()])->save();
    $other = Person::query()->create(['first_name' => 'Marc', 'last_name' => 'Petit', 'email' => 'marc.petit@example.test']);
    fbContract($dossier, $person->id, '2026-09-01', '2026-12-31', $other->id);
    $before = FollowUpLink::query()->count();
    // October signed by the apprentice: no monthly link; the former tutor's link reminds nobody.
    expect(caRun('2026-11-10'))->toBe(0)
        ->and(FollowUpLink::query()->count())->toBe($before);
});

it('never reminds through the pages of an apprentice in the trash or anonymised, nor a tutor in the trash', function () {
    [$dossier, $person, $tutor] = caApprentice();
    caRun('2026-10-01');
    $page = caPage($dossier, $person, '2026-09');
    $page->forceFill(['trainee_signed_at' => now()])->save();
    app(FollowUpLinks::class)->send($page->fresh(), FollowUpLink::TUTOR, admin(true));
    $page->forceFill(['trainee_signed_at' => null])->save();

    $person->delete();
    expect(caRun('2026-10-08'))->toBe(0);
    $person->restore();
    Person::query()->whereKey($person->id)->toBase()->update(['anonymised_at' => now()]);
    expect(caRun('2026-10-09'))->toBe(0);
    Person::query()->whereKey($person->id)->toBase()->update(['anonymised_at' => null]);

    // The apprentice back: only his own reminder, the tutor in the trash gets none.
    $tutor->delete();
    expect(caRun('2026-10-10'))->toBe(1)
        ->and(FollowUpLink::query()->where('signer', FollowUpLink::TUTOR)->whereNull('closed_at')->count())->toBe(1);
});

it('gives the claim back after an unexpected error while sending, so the next run sends the link and its reminder', function () {
    caApprentice();
    $fail = true;
    FollowUpLink::creating(function () use (&$fail): void {
        if ($fail) {
            throw new RuntimeException('Panne imprévue');
        }
    });

    expect(caRun('2026-10-01'))->toBe(0)
        ->and(DB::table('automation_sends')->count())->toBe(0);
    $fail = false;
    expect(caRun('2026-10-02'))->toBe(1);

    $fail = true;
    expect(caRun('2026-10-09'))->toBe(0)
        ->and(DB::table('automation_sends')->where('kind', AutomationSends::BOOKLET_REMINDER)->count())->toBe(0);
    $fail = false;
    expect(caRun('2026-10-10'))->toBe(1);
});
