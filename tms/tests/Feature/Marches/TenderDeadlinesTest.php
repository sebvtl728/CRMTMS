<?php

use App\Modules\Core\Todo\TodoSources;
use App\Modules\Marches\MarchesSettings;
use App\Modules\Marches\Tenders\TenderDeadlineMail;
use App\Modules\Marches\Tenders\TenderWriter;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Mail;

require_once __DIR__.'/Support/tenders.php';

beforeEach(function () {
    mkSetUp();
    $this->travelTo(CarbonImmutable::parse('2027-01-04 10:00', 'Europe/Paris'));
    $this->user = admin(twoFactor: true);
    $this->actingAs($this->user);
    Mail::fake();
});

function tlRun(string $day): void
{
    test()->travelTo(CarbonImmutable::parse($day.' 07:00', 'Europe/Paris'));
    test()->artisan('tms:marches:tender-deadlines')->assertSuccessful();
}

it('mails the responsible seven then two days before the deadline, once each even when run twice', function () {
    $tender = tdCreate(['deadline_at' => '2027-01-15T12:00']);

    tlRun('2027-01-07');
    Mail::assertNothingSent();
    tlRun('2027-01-08');
    tlRun('2027-01-08');
    Mail::assertSent(TenderDeadlineMail::class, 1);
    Mail::assertSent(TenderDeadlineMail::class, fn (TenderDeadlineMail $m) => $m->hasTo($this->user->email) && $m->days === 7);

    tlRun('2027-01-13');
    tlRun('2027-01-13');
    Mail::assertSent(TenderDeadlineMail::class, 2);
    Mail::assertSent(TenderDeadlineMail::class, fn (TenderDeadlineMail $m) => $m->days === 2);
    expect($tender->fresh()->deadline_notice_sent)->toBe(['2027-01-15T12:00:00+01:00:7', '2027-01-15T12:00:00+01:00:2']);
});

it('mails again when the deadline moves, never for a closed appel d\'offres or one without deadline', function () {
    $tender = tdCreate(['deadline_at' => '2027-01-15T12:00']);
    tdCreate(['consultation_ref' => 'SANS-DATE', 'deadline_at' => '']);
    $closed = tdCreate(['consultation_ref' => 'CLOS', 'deadline_at' => '2027-01-15T12:00']);
    tdLot($closed, '1', '100.00', 'Perdu');

    tlRun('2027-01-08');
    Mail::assertSent(TenderDeadlineMail::class, 1);

    // Days later the test session has expired: the writer the route uses.
    app(TenderWriter::class)->update($tender, ['deadline_at' => '2027-01-20T12:00'], $this->user);
    expect($tender->fresh()->deadline_at->format('d/m/Y'))->toBe('20/01/2027');
    tlRun('2027-01-13');
    Mail::assertSent(TenderDeadlineMail::class, 2);
    Mail::assertSent(TenderDeadlineMail::class, fn (TenderDeadlineMail $m) => $m->days === 7 && str_contains($m->deadline, '20/01/2027'));
});

it('counts in « À traiter » the open appels d\'offres of the responsible due within the notice or missing a document', function () {
    $other = userWithPermissions(['crm.opportunities.view']);
    tdCreate(['deadline_at' => '2027-01-09T12:00']);
    tdCreate(['consultation_ref' => 'LOIN', 'deadline_at' => '2027-02-20T12:00']);

    $row = fn ($user) => collect(TodoSources::for($user))->firstWhere('key', 'marches.tenders');

    expect($row($this->user))->toMatchArray(['group' => 'Marchés', 'count' => 1, 'url' => '/crm/opportunities/kanban?kind=tender&mine=1'])
        ->and($row($other)['count'] ?? 0)->toBe(0);
});

it('keeps the notice of the appels d\'offres between 1 and 60 days, 7 by default', function () {
    expect(MarchesSettings::tenderNoticeDays())->toBe(7);

    $this->put('/admin/marches-settings', ['ending_notice_days' => 30, 'tender_notice_days' => 61])
        ->assertSessionHasErrors(['tender_notice_days' => 'Le préavis des appels d\'offres est un nombre de jours de 1 à 60.']);
    $this->put('/admin/marches-settings', ['ending_notice_days' => 30, 'tender_notice_days' => 10])->assertSessionHasNoErrors();
    expect(MarchesSettings::tenderNoticeDays())->toBe(10);
});
