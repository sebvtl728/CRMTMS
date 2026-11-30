<?php

use App\Modules\Admissions\Booklet\BookletLink;
use App\Modules\Admissions\Booklet\SendBookletLink;
use App\Modules\Core\Companies\Company;
use App\Modules\Crm\People\Person;
use App\Modules\Sessions\Booklets\FollowUpLink;
use App\Modules\Sessions\Booklets\FollowUpMail;
use App\Modules\Sessions\Booklets\SendFollowUpLink;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

require_once __DIR__.'/Support/admissions.php';
require_once __DIR__.'/Support/booklet.php';

/*
 * A link of the apprenticeship booklet queued before the update (job
 * Admissions SendBookletLink, same class and payload) is sent by the
 * follow-up booklet after it: it neither fails nor leaves a wrong status.
 */

beforeEach(function () {
    adSetUp();
    Company::factory()->default()->create();
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-02-15 10:00', 'Europe/Paris'));
    Mail::fake();
    $this->c = bookletApprentice();
    Person::query()->whereKey($this->c->person_id)->update(['email' => 'lea.durand@example.test']);
    $this->token = Str::random(40);
    // As the former BookletLinks::send left it, its job still in the queue.
    $this->linkId = tkLink($this->c, '2027-01-01', 'apprentice', ['token_hash' => hash('sha256', $this->token),
        'email' => 'lea.durand@example.test', 'sent_at' => null, 'email_status' => 'pending']);
    Queue::fake();
});

afterEach(fn () => CarbonImmutable::setTestNow());

/** Runs the queued SendFollowUpLink of the link, as the worker would. */
function sblRunQueued(string $linkId, string $token): void
{
    Queue::assertPushed(SendFollowUpLink::class, fn (SendFollowUpLink $job) => $job->linkId === $linkId && $job->token === $token);
    app()->call([new SendFollowUpLink($linkId, $token), 'handle']);
}

it('sends a link taken over through the follow-up booklet, which sets its status', function () {
    Artisan::call('tms:booklets:migrate');

    app()->call([new SendBookletLink($this->linkId, $this->token), 'handle']);
    sblRunQueued($this->linkId, $this->token);

    Mail::assertSent(FollowUpMail::class, fn (FollowUpMail $mail) => $mail->hasTo('lea.durand@example.test') && str_contains($mail->text, '/livret/'.$this->token));
    expect(FollowUpLink::query()->findOrFail($this->linkId)->email_status)->toBe('sent')
        // the former row is never written
        ->and(BookletLink::query()->findOrFail($this->linkId)->email_status)->toBe('pending');
    $this->get('/livret/'.$this->token)->assertOk();
});

it('takes the candidature over first when the job runs before tms:booklets:migrate', function () {
    app()->call([new SendBookletLink($this->linkId, $this->token), 'handle']);
    sblRunQueued($this->linkId, $this->token);

    expect(FollowUpLink::query()->findOrFail($this->linkId)->email_status)->toBe('sent');
    Mail::assertSent(FollowUpMail::class);
});

it('ticks « Livret de suivi » on the training when the job takes a centre part over', function () {
    DB::table('trainings')->where('id', $this->c->training_id)->update(['follow_up_booklet' => false]);
    tkRow('booklet_months', $this->c, ['month' => '2027-01-01', 'place' => 'centre', 'apprentice_entries' => ['w1' => 'Cours de cuisine']]);

    app()->call([new SendBookletLink($this->linkId, $this->token), 'handle']);

    expect((bool) DB::table('trainings')->where('id', $this->c->training_id)->value('follow_up_booklet'))->toBeTrue();
});

it('sends nothing and does not fail for a link that cannot be taken over', function () {
    $c = adCandidature(); // no dossier
    $token = Str::random(40);
    $id = tkLink($c, '2027-01-01', 'apprentice', ['token_hash' => hash('sha256', $token), 'email_status' => 'pending']);

    app()->call([new SendBookletLink($id, $token), 'handle']);

    Queue::assertNotPushed(SendFollowUpLink::class);
    Mail::assertNothingSent();
    expect(FollowUpLink::query()->count())->toBe(0);
});

it('keeps the payload of the former job', function () {
    $job = unserialize(serialize(new SendBookletLink($this->linkId, $this->token)));

    expect($job)->toBeInstanceOf(SendBookletLink::class)
        ->and($job->linkId)->toBe($this->linkId)->and($job->token)->toBe($this->token);
});
