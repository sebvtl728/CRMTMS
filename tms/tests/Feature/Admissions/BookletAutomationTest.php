<?php

use App\Modules\Admissions\Alternance\AlternanceContract;
use App\Modules\Admissions\Booklet\BookletLink;
use App\Modules\Admissions\Booklet\BookletTakeOver;
use App\Modules\Core\Automation\AutomationSends;
use App\Modules\Core\Automation\AutomationSettings;
use App\Modules\Core\Automation\DailyAutomations;
use App\Modules\Core\Companies\Company;
use App\Modules\Crm\People\Person;
use App\Modules\Sessions\Booklets\FollowUpLink;
use App\Modules\Sessions\Booklets\SendFollowUpLink;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

require_once __DIR__.'/Support/admissions.php';
require_once __DIR__.'/Support/booklet.php';

/*
 * The automation of the apprenticeship booklet now runs on the follow-up
 * booklet (Sessions\Booklets\CompanyAutomation): what the former automation
 * sent before the switch is never sent again (spec 2026-11-30, review focus 5).
 */

beforeEach(function () {
    adSetUp();
    Company::factory()->default()->create();
    Http::fake(); // the alternance convention issued with the dossier
    $this->c = bookletApprentice(); // contract 04/01/2027 – 31/03/2027
    Person::query()->whereKey($this->c->person_id)->update(['email' => 'lea.durand@example.test']);
    AutomationSettings::save(['booklet' => true]);
    Queue::fake();
});

afterEach(fn () => CarbonImmutable::setTestNow());

function abRun(string $day): ?int
{
    CarbonImmutable::setTestNow(CarbonImmutable::parse($day.' 07:15', 'Europe/Paris'));

    return DailyAutomations::runAll(CarbonImmutable::now('Europe/Paris')->startOfDay())['booklet'] ?? null;
}

/** As the former automation did on $day: the claim of the candidature, then the link of the former tables. */
function abFormerSend(string $day, string $kind, string $occurrence, string $month, string $signer): void
{
    CarbonImmutable::setTestNow(CarbonImmutable::parse($day.' 07:15', 'Europe/Paris'));
    AutomationSends::claim($kind, test()->c->id, $occurrence);
    // A new link closed the open one of the month and signer.
    DB::table('booklet_links')->where('candidature_id', test()->c->id)->where('month', $month.'-01')->where('signer', $signer)
        ->whereNull('closed_at')->update(['closed_at' => now()]);
    tkLink(test()->c, $month.'-01', $signer, ['created_at' => now(), 'sent_at' => now(), 'expires_at' => now()->addDays(30),
        'email' => $signer === 'apprentice' ? 'lea.durand@example.test' : 'paul.martin@example.test',
        'person_id' => $signer === 'apprentice' ? test()->c->person_id : AlternanceContract::query()->value('tutor_person_id')]);
}

it('never sends again the monthly link the former automation sent', function () {
    abFormerSend('2027-02-01', AutomationSends::BOOKLET, '2027-01:apprentice', '2027-01', 'apprentice');
    app(BookletTakeOver::class)->run();
    Queue::fake();

    expect(abRun('2027-02-02'))->toBe(0)
        ->and(FollowUpLink::query()->count())->toBe(1) // the former link, taken over
        ->and(BookletLink::query()->count())->toBe(1);
    Queue::assertNotPushed(SendFollowUpLink::class);
});

it('never sends a second J+7 reminder after the switch, then J+14 once', function () {
    abFormerSend('2027-02-01', AutomationSends::BOOKLET, '2027-01:apprentice', '2027-01', 'apprentice');
    abFormerSend('2027-02-08', AutomationSends::BOOKLET_REMINDER, '2027-01:apprentice:1', '2027-01', 'apprentice');
    app(BookletTakeOver::class)->run();
    $before = FollowUpLink::query()->count();

    expect(abRun('2027-02-09'))->toBe(0)
        ->and(FollowUpLink::query()->count())->toBe($before)
        ->and(abRun('2027-02-15'))->toBe(1)
        ->and(FollowUpLink::query()->count())->toBe($before + 1)
        ->and(abRun('2027-02-16'))->toBe(0)
        // Nothing is written to the former tables any more.
        ->and(BookletLink::query()->count())->toBe(2);
});

it('sends the next month on the follow-up booklet only', function () {
    expect(abRun('2027-02-01'))->toBe(1)
        ->and(BookletLink::query()->count())->toBe(0)
        ->and(FollowUpLink::query()->sole()->signer)->toBe(FollowUpLink::TRAINEE);
});
