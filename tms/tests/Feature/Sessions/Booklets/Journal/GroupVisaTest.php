<?php

use App\Exceptions\UserFacingHttpException;
use App\Modules\Core\Access\AccessScope;
use App\Modules\Crm\People\Person;
use App\Modules\Sessions\Booklets\CentrePages;
use App\Modules\Sessions\Booklets\FollowUpPage;
use App\Modules\Sessions\Booklets\Journal\MonthJournal;
use App\Modules\Sessions\Booklets\Journal\SeanceJournals;
use App\Modules\Sessions\Dossiers\Dossier;
use App\Modules\Sessions\Permissions;
use App\Modules\Sessions\Planning\Seance;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/../../Support/lot2a.php';
require_once __DIR__.'/../../Support/planning.php';
require_once __DIR__.'/../../Support/signing.php';
require_once __DIR__.'/../../Support/journal.php';

beforeEach(function () {
    plSetUp();
    Storage::fake('local');
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-02 10:00', 'Europe/Paris'));
});

afterEach(fn () => CarbonImmutable::setTestNow());

/** The month is complete for these trainees (present, work written). */
function gvComplete(array $seances, array $enrolments): void
{
    foreach ($seances as $seance) {
        app(SeanceJournals::class)->saveWork($seance, 'Entrées froides', [], 0, sjUser());
        foreach ($enrolments as $e) {
            sjAttend($seance, $e);
        }
    }
}

it('visas the ready booklets alone: complete and signed; says what the others miss, and whose séance', function () {
    ['session' => $session, 'seances' => [$one, $two], 'enrolments' => [$ready, $unsigned, $missing]] = sjGroup(['Alix', 'Bruno', 'Chloé'], ['2026-10-05', '2026-10-06']);
    $trainer = plTrainer();
    Seance::query()->whereKey($two->id)->update(['trainer_id' => $trainer->id]);
    gvComplete([$one, $two], [$ready, $unsigned]);
    sjAttend($one, $missing);
    foreach ([$ready, $missing] as $e) {
        CentrePages::markTraineePaper($e->dossier_id, $e->person_id, '2026-10', sjUser());
    }
    $this->actingAs(sjUser());
    $url = "/livrets/sessions/{$session->id}/mois/2026-10";

    $this->get($url)->assertOk()->assertInertia(fn (Assert $p) => $p->component('sessions/booklets/visa')
        ->where('month', '2026-10')->has('rows', 3)
        ->where('rows.0.state', 'ready')->where('rows.0.complete', 2)->where('rows.0.total', 2)->where('rows.0.signed', 'paper')
        ->where('rows.1.state', 'to_sign')->where('rows.1.signed', null)
        ->where('rows.2.state', 'incomplete')->where('rows.2.complete', 1)
        ->has('rows.2.missing', 1)->where('rows.2.missing.0.date', '2026-10-06')->where('rows.2.missing.0.what', 'attendance')
        ->whereNot('rows.2.missing.0.trainer', null));

    $this->post("{$url}/visa")->assertRedirect()->assertSessionHas('success', '1 livret visé.');
    expect(FollowUpPage::query()->whereNotNull('visa_at')->sole()->person_id)->toBe($ready->person_id);
    $this->get($url)->assertInertia(fn (Assert $p) => $p->where('rows.0.state', 'visaed')->where('rows.0.visa.at', '02/11/2026'));
    $this->post("{$url}/visa")->assertSessionHas('error');
});

it('waits for the last séance of the month', function () {
    ['session' => $session, 'seances' => [$past], 'enrolments' => [$lea]] = sjGroup(['Durand'], ['2026-11-01', '2026-11-20']);
    gvComplete([$past], [$lea]);
    CentrePages::markTraineePaper($lea->dossier_id, $lea->person_id, '2026-11', sjUser());

    $this->actingAs(sjUser())->get("/livrets/sessions/{$session->id}/mois/2026-11")
        ->assertInertia(fn (Assert $p) => $p->where('rows.0.state', 'future')->where('rows.0.last', '2026-11-20'));
});

it('one refusal never undoes the others', function () {
    ['session' => $session, 'seances' => $seances, 'enrolments' => [$a, $b]] = sjGroup(['Alix', 'Bruno']);
    gvComplete($seances, [$a, $b]);
    foreach ([$a, $b] as $e) {
        CentrePages::markTraineePaper($e->dossier_id, $e->person_id, '2026-10', sjUser());
    }
    // The booklet of the first one fails when it is saved.
    FollowUpPage::updating(function (FollowUpPage $page) use ($a) {
        if ($page->person_id === $a->person_id && $page->visa_at !== null) {
            throw new UserFacingHttpException(409, 'Refus.');
        }
    });

    $this->actingAs(sjUser())->post("/livrets/sessions/{$session->id}/mois/2026-10/visa")
        ->assertSessionHas('success', '1 livret visé.')->assertSessionHas('error', fn ($e) => str_contains($e, 'Léa Alix'));
    expect(FollowUpPage::query()->whereNotNull('visa_at')->sole()->person_id)->toBe($b->person_id);
});

it('is open to the trainer of the session, not to another one nor without the right', function () {
    ['session' => $session, 'seances' => [$seance], 'enrolments' => [$lea]] = sjGroup();
    $scope = [Permissions::SEANCES_VIEW => AccessScope::Trainer, Permissions::ATTENDANCE_MANAGE => AccessScope::Trainer, Permissions::BOOKLETS_MANAGE => AccessScope::Trainer];
    $user = l2User($scope);
    $trainer = plTrainer();
    $trainer->forceFill(['user_id' => $user->id])->save();
    $url = "/livrets/sessions/{$session->id}/mois/2026-10";

    $this->actingAs($user)->get($url)->assertNotFound();
    Seance::query()->whereKey($seance->id)->update(['trainer_id' => $trainer->id]);
    $this->get($url)->assertOk();
    $this->get("/livrets/sessions/{$session->id}/mois/2026-13")->assertNotFound();
    $this->get("{$url}/signer/{$lea->dossier_id}/{$lea->person_id}")->assertOk();
    // A finished month still to visa is offered in « Mon planning ».
    $this->get('/mon-planning')->assertInertia(fn (Assert $p) => $p->where('to_visa.0.href', $url)->has('to_visa', 1));
    $this->actingAs(l2User([Permissions::SEANCES_VIEW => AccessScope::All]))->get($url)->assertForbidden();
});

it('has them sign one after the other: each one reads his own month only', function () {
    ['session' => $session, 'seances' => [$seance], 'enrolments' => [$a, $b, $signed]] = sjGroup(['Alix', 'Bruno', 'Chloé']);
    gvComplete([$seance], [$a, $b, $signed]);
    foreach ([$a, $b] as $e) {
        app(SeanceJournals::class)->saveObservation($seance, $e->dossier_id, $e->person_id, 'Avis '.$e->person_id, sjUser());
    }
    CentrePages::markTraineePaper($signed->dossier_id, $signed->person_id, '2026-10', sjUser());
    $this->actingAs(sjUser());
    $url = "/livrets/sessions/{$session->id}/mois/2026-10/signer";

    $list = $this->get($url)->assertOk()->assertInertia(fn (Assert $p) => $p->component('sessions/booklets/sign')->has('waiting', 2)
        ->where('waiting.0.name', 'Léa Alix')->missing('waiting.0.journal'));
    expect($list->getContent())->not->toContain('Avis')->not->toContain('Entrées froides');

    $mine = $this->getJson("{$url}/{$a->dossier_id}/{$a->person_id}")->assertOk()
        ->assertJsonPath('journal.rows.0.work', 'Entrées froides')->assertJsonPath('journal.rows.0.observation', 'Avis '.$a->person_id);
    expect($mine->getContent())->not->toContain($b->person_id);
    expect($mine->headers->get('Cache-Control'))->toContain('no-store');

    $body = ['drawing' => sigDrawing(), 'entries' => ['w1' => 'J\'ai aimé'], 'fingerprint' => $mine->json('journal.fingerprint')];
    $this->postJson("{$url}/{$a->dossier_id}/{$a->person_id}", ['fingerprint' => str_repeat('0', 64)] + $body)->assertStatus(409);
    $this->postJson("{$url}/{$a->dossier_id}/{$a->person_id}", $body)->assertCreated();
    $page = FollowUpPage::query()->where('person_id', $a->person_id)->sole();
    expect($page->trainee_signed_at)->not->toBeNull()->and($page->trainee_signer_name)->toBe('Léa Alix')
        ->and($page->entries['w1'])->toBe('J\'ai aimé')->and(MonthJournal::covers($page, $seance->id))->toBeTrue();
    $this->postJson("{$url}/{$a->dossier_id}/{$a->person_id}", $body)->assertStatus(409);
    $this->get($url)->assertInertia(fn (Assert $p) => $p->has('waiting', 1)->where('waiting.0.name', 'Léa Bruno'));
    // Someone of another session is not reached from here.
    ['enrolments' => [$other]] = sjGroup(['Zoé']);
    $this->getJson("{$url}/{$other->dossier_id}/{$other->person_id}")->assertNotFound();
});

it('offers the visa of the last finished month from the list filtered by session', function () {
    ['session' => $session] = sjGroup();
    $this->actingAs(sjUser())->get("/livrets?session={$session->id}")
        ->assertInertia(fn (Assert $p) => $p->where('visa_href', "/livrets/sessions/{$session->id}/mois/2026-10"));
    $this->get('/livrets')->assertInertia(fn (Assert $p) => $p->where('visa_href', null));
});

it('reads the group in a fixed number of queries', function () {
    $count = function (int $n): int {
        ['session' => $session, 'seances' => $seances, 'enrolments' => $enrolments] = sjGroup(array_map(fn (int $i) => "Nom{$i}", range(1, $n)), ['2026-10-05', '2026-10-06']);
        gvComplete([$seances[0]], $enrolments);
        $this->actingAs(sjUser());
        DB::enableQueryLog();
        DB::flushQueryLog();
        $this->get("/livrets/sessions/{$session->id}/mois/2026-10")->assertOk();
        $n = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $n;
    };
    $count(1);

    expect($count(8))->toBe($count(2));
});

it('asks no more for a month whose booklets are all visaed, whoever left before it', function () {
    ['session' => $session, 'seances' => $seances, 'enrolments' => [$here, $gone]] = sjGroup(['Alix', 'Bruno']);
    $gone->forceFill(['left_on' => '2026-10-02'])->save();
    $trainer = plTrainer();
    $user = l2User([Permissions::SEANCES_VIEW => AccessScope::Trainer, Permissions::BOOKLETS_MANAGE => AccessScope::Trainer]);
    $trainer->forceFill(['user_id' => $user->id])->save();
    Seance::query()->whereKey($seances[0]->id)->update(['trainer_id' => $trainer->id]);
    $this->actingAs($user)->get('/mon-planning')->assertInertia(fn (Assert $p) => $p->has('to_visa', 1));

    CentrePages::visa($here->dossier_id, $here->person_id, '2026-10', $user);

    $this->get('/mon-planning')->assertInertia(fn (Assert $p) => $p->has('to_visa', 0));
});

it('offers no visa of booklets the linked trainer does not follow', function () {
    ['seances' => [$seance]] = sjGroup();
    $trainer = plTrainer();
    $user = l2User([Permissions::SEANCES_VIEW => AccessScope::All, Permissions::BOOKLETS_MANAGE => AccessScope::Own]);
    $trainer->forceFill(['user_id' => $user->id])->save();
    Seance::query()->whereKey($seance->id)->update(['trainer_id' => $trainer->id]);

    $this->actingAs($user)->get('/mon-planning')->assertInertia(fn (Assert $p) => $p->has('to_visa', 0));
});

it('reaches here every booklet the user reaches elsewhere, and no other one of the group', function () {
    ['session' => $session, 'seances' => $seances, 'enrolments' => [$mine]] = sjGroup(['Alix', 'Bruno']);
    $trainer = plTrainer();
    $user = l2User([Permissions::BOOKLETS_MANAGE => AccessScope::Trainer]);
    $trainer->forceFill(['user_id' => $user->id])->save();
    // His own séance is in another session of the same dossier.
    ['session' => $other, 'seances' => [$his]] = sjGroup([]);
    Seance::query()->whereKey($his->id)->update(['trainer_id' => $trainer->id]);
    l2Enrol(Dossier::query()->findOrFail($mine->dossier_id), $other, Person::query()->findOrFail($mine->person_id));

    $this->actingAs($user)->get("/livrets/sessions/{$session->id}/mois/2026-10")->assertOk()
        ->assertInertia(fn (Assert $p) => $p->has('rows', 1)->where('rows.0.person_id', $mine->person_id));
});

it('waits for the last séance of the day, and has nobody sign a month still running', function () {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-10-05 08:00', 'Europe/Paris'));
    ['session' => $session, 'enrolments' => [$lea]] = sjGroup();
    $url = "/livrets/sessions/{$session->id}/mois/2026-10";
    $this->actingAs(sjUser())->get($url)->assertInertia(fn (Assert $p) => $p->where('rows.0.state', 'future'));
    $this->get("{$url}/signer")->assertInertia(fn (Assert $p) => $p->has('waiting', 0));
    expect(fn () => CentrePages::visa($lea->dossier_id, $lea->person_id, '2026-10', sjUser()))->toThrow(UserFacingHttpException::class);

    // Once it has begun, they may sign before leaving.
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-10-05 11:45', 'Europe/Paris'));
    $this->flushSession()->actingAs(sjUser());
    $this->get($url)->assertInertia(fn (Assert $p) => $p->where('rows.0.state', 'incomplete'));
    $this->get("{$url}/signer")->assertInertia(fn (Assert $p) => $p->has('waiting', 1));
});

it('checks under the lock that a booklet is still ready', function () {
    ['seances' => [$seance], 'enrolments' => [$lea]] = sjGroup();
    gvComplete([$seance], [$lea]);

    expect(fn () => CentrePages::visa($lea->dossier_id, $lea->person_id, '2026-10', sjUser(), ready: true))->toThrow(UserFacingHttpException::class);
    CentrePages::markTraineePaper($lea->dossier_id, $lea->person_id, '2026-10', sjUser());
    CentrePages::visa($lea->dossier_id, $lea->person_id, '2026-10', sjUser(), ready: true);
    expect(FollowUpPage::query()->sole()->visa_at)->not->toBeNull();
});

it('keeps the weekly observations the trainee read once he has signed', function () {
    ['seances' => [$seance], 'enrolments' => [$lea]] = sjGroup();
    gvComplete([$seance], [$lea]);
    CentrePages::saveObservations($lea->dossier_id, $lea->person_id, '2026-10', ['w1' => 'Bien'], sjUser());
    CentrePages::markTraineePaper($lea->dossier_id, $lea->person_id, '2026-10', sjUser());

    expect(fn () => CentrePages::saveObservations($lea->dossier_id, $lea->person_id, '2026-10', ['w1' => 'Mal'], sjUser()))->toThrow(UserFacingHttpException::class)
        ->and(CentrePages::observations($lea->dossier_id, $lea->person_id, '2026-10')['w1'])->toBe('Bien');
});
