<?php

use App\Modules\Core\Access\AccessScope;
use App\Modules\Core\Users\User;
use App\Modules\Sessions\Booklets\CentrePages;
use App\Modules\Sessions\Booklets\FollowUpGrid;
use App\Modules\Sessions\Booklets\Journal\SeanceJournal;
use App\Modules\Sessions\Booklets\Journal\SeanceJournals;
use App\Modules\Sessions\Booklets\Journal\SeanceObservation;
use App\Modules\Sessions\Permissions;
use App\Modules\Sessions\Planning\EnrolmentAdjustment;
use App\Modules\Sessions\Planning\Seance;
use App\Modules\Sessions\Trainers\Trainer;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/../../Support/lot2a.php';
require_once __DIR__.'/../../Support/planning.php';
require_once __DIR__.'/../../Support/journal.php';

beforeEach(function () {
    plSetUp();
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-10-15 10:00', 'Europe/Paris'));
});

afterEach(fn () => CarbonImmutable::setTestNow());

/**
 * A trainer (« Ses séances » for the séances, the attendance and the booklets) and his account.
 *
 * @return array{0: User, 1: Trainer}
 */
function spTrainer(bool $booklets = true): array
{
    $user = l2User([Permissions::SEANCES_VIEW => AccessScope::Trainer, Permissions::ATTENDANCE_MANAGE => AccessScope::Trainer,
        ...($booklets ? [Permissions::BOOKLETS_MANAGE => AccessScope::Trainer] : [])]);
    $trainer = plTrainer();
    $trainer->forceFill(['user_id' => $user->id])->save();

    return [$user, $trainer];
}

it('opens to the trainer his séance with the booklet of the group; another séance is not found', function () {
    ['seances' => [$mine, $other], 'enrolments' => [$lea]] = sjGroup(['Durand'], ['2026-10-05', '2026-10-06']);
    [$user, $trainer] = spTrainer();
    Seance::query()->whereKey($mine->id)->update(['trainer_id' => $trainer->id]);
    sjAttend($mine, $lea);

    $this->actingAs($user)->get("/seances/{$mine->id}")->assertOk()->assertInertia(fn (Assert $p) => $p
        ->component('sessions/seance')->where('seance.id', $mine->id)->where('back.href', '/mon-planning?view=week&date=2026-10-05')
        ->where('booklet.revision', 0)->where('booklet.closed', null)
        ->has('booklet.types.0.competences', 2)
        ->where('booklet.trainees.0.name', 'Léa Durand')->where('booklet.trainees.0.status', 'present')->where('booklet.trainees.0.can', true));
    $this->get("/seances/{$other->id}")->assertNotFound();
    $this->putJson("/seances/{$other->id}/livret/travail", ['work' => 'x', 'competences' => [], 'revision' => 0])->assertNotFound();
});

it('saves the work, the marks and the observations from the page', function () {
    ['seances' => [$seance], 'enrolments' => [$lea, $noe]] = sjGroup(['Durand', 'Petit']);
    [$user, $trainer] = spTrainer();
    Seance::query()->whereKey($seance->id)->update(['trainer_id' => $trainer->id]);
    sjAttend($seance, $lea);
    sjAttend($seance, $noe);
    $this->actingAs($user);
    $url = "/seances/{$seance->id}/livret";

    $this->putJson("{$url}/travail", ['work' => 'Entrées froides', 'competences' => [sjKey()], 'revision' => 0])->assertOk()
        ->assertJsonPath('work', 'Entrées froides')->assertJsonPath('revision', 1)->assertJsonPath('competences', [sjKey()]);
    $this->putJson("{$url}/travail", ['work' => 'Autre', 'competences' => [], 'revision' => 0])->assertStatus(409);
    $this->putJson("{$url}/cotes", ['key' => sjKey(), 'level' => 'ECA', ...sjPair($noe)])->assertOk()->assertJsonPath('kept', []);
    $this->putJson("{$url}/cotes", ['key' => sjKey(), 'level' => 'A'])->assertOk()->assertJsonPath('kept', ['Léa Petit'])
        ->assertJsonPath('trainees.0.marks', [sjKey() => 'A'])->assertJsonPath('trainees.1.marks', [sjKey() => 'ECA']);
    $this->putJson("{$url}/cotes", ['key' => sjKey(), 'level' => 'A', 'replace' => true])->assertOk()->assertJsonPath('trainees.1.marks', [sjKey() => 'A']);
    $this->putJson("{$url}/observation", ['text' => 'Bonne organisation', ...sjPair($lea)])->assertOk()->assertJsonPath('trainees.0.observation', 'Bonne organisation');
    // Read before a colleague wrote: refused, never overwritten.
    $this->putJson("{$url}/observation", ['text' => 'Autre avis', 'read' => null, ...sjPair($lea)])->assertStatus(409);
    $this->putJson("{$url}/observation", ['text' => str_repeat('a', 501), ...sjPair($lea)])->assertJsonValidationErrors('text');

    expect(SeanceJournal::query()->sole()->updated_by)->toBe($user->id)->and(SeanceObservation::query()->count())->toBe(1);
});

it('has the trainer write on a catch-up trainee of another session, whose booklet stays closed to him', function () {
    ['seances' => [$host]] = sjGroup(['Durand']);
    ['enrolments' => [$guest]] = sjGroup(['Roux'], ['2026-10-06']);
    [$user, $trainer] = spTrainer();
    Seance::query()->whereKey($host->id)->update(['trainer_id' => $trainer->id]);
    EnrolmentAdjustment::query()->create(['enrolment_id' => $guest->id, 'kind' => EnrolmentAdjustment::ADDED_SEANCE, 'seance_id' => $host->id]);
    $this->actingAs($user);

    $this->get("/seances/{$host->id}")->assertInertia(fn (Assert $p) => $p->has('booklet.trainees', 2)
        ->where('booklet.trainees.1.guest', true)->where('booklet.trainees.1.can', true));
    $this->putJson("/seances/{$host->id}/livret/observation", ['text' => 'Rattrape bien', ...sjPair($guest)])->assertOk();
    $this->get("/livrets/{$guest->dossier_id}/{$guest->person_id}")->assertNotFound();
});

it('shows without entry who is out of the scope of the booklets, and no booklet block without the right', function () {
    ['seances' => [$seance], 'enrolments' => [$lea]] = sjGroup();
    app(SeanceJournals::class)->saveObservation($seance, $lea->dossier_id, $lea->person_id, 'Réservé', sjUser());
    $own = l2User([Permissions::SEANCES_VIEW => AccessScope::All, Permissions::ATTENDANCE_MANAGE => AccessScope::All, Permissions::BOOKLETS_MANAGE => AccessScope::Own]);

    $response = $this->actingAs($own)->get("/seances/{$seance->id}")->assertOk()->assertInertia(fn (Assert $p) => $p
        ->where('booklet.trainees.0.can', false)->where('booklet.trainees.0.observation', null)->where('booklet.closed', 'scope'));
    expect($response->getContent())->not->toContain('Réservé');
    $this->putJson("/seances/{$seance->id}/livret/observation", ['text' => 'x', ...sjPair($lea)])->assertStatus(422);
    $this->putJson("/seances/{$seance->id}/livret/travail", ['work' => 'x', 'competences' => [], 'revision' => 0])->assertForbidden();

    $none = l2User([Permissions::SEANCES_VIEW => AccessScope::All, Permissions::ATTENDANCE_MANAGE => AccessScope::All]);
    $this->actingAs($none)->get("/seances/{$seance->id}")->assertOk()->assertInertia(fn (Assert $p) => $p->where('booklet', null));
    $this->putJson("/seances/{$seance->id}/livret/travail", ['work' => 'x', 'competences' => [], 'revision' => 0])->assertForbidden();
});

it('says why nothing is written: to come, cancelled, month visaed or signed', function () {
    ['seances' => [$past, $future], 'enrolments' => [$lea]] = sjGroup(['Durand'], ['2026-10-05', '2026-10-16']);
    $this->actingAs(sjUser());
    $this->get("/seances/{$future->id}")->assertInertia(fn (Assert $p) => $p->where('booklet.closed', 'future'));

    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-10-31 10:00', 'Europe/Paris'));
    // Two weeks later: the login of the first visit has expired.
    $this->flushSession()->actingAs(sjUser());
    app(SeanceJournals::class)->saveWork($past, 'Entrées froides', [], 0, sjUser());
    sjAttend($past, $lea);
    CentrePages::markTraineePaper($lea->dossier_id, $lea->person_id, '2026-10', sjUser());
    $this->get("/seances/{$past->id}")->assertInertia(fn (Assert $p) => $p->where('booklet.trainees.0.locked', 'signed'));
    CentrePages::visa($lea->dossier_id, $lea->person_id, '2026-10', sjUser());
    $this->get("/seances/{$past->id}")->assertInertia(fn (Assert $p) => $p->where('booklet.trainees.0.locked', 'visa'));
    Seance::query()->whereKey($past->id)->update(['status' => 'cancelled', 'cancel_reason' => 'Motif']);
    $this->get("/seances/{$past->id}")->assertInertia(fn (Assert $p) => $p->where('booklet.closed', 'cancelled'));
});

it('says which competences a trainee of another training does not have', function () {
    ['seances' => [$host]] = sjGroup(['Durand']);
    ['enrolments' => [$guest], 'session' => $session] = sjGroup(['Roux'], ['2026-10-06']);
    $other = l2Training('Cuisine froide');
    $session->forceFill(['training_id' => $other->id])->save();
    $other->forceFill(['follow_up_booklet' => true, 'competences' => [['title' => 'Cuisine', 'competences' => [['title' => 'Cuissons', 'skills' => []]]]]])->save();
    EnrolmentAdjustment::query()->create(['enrolment_id' => $guest->id, 'kind' => EnrolmentAdjustment::ADDED_SEANCE, 'seance_id' => $host->id]);
    sjAttend($host, $guest);

    $this->actingAs(sjUser())->get("/seances/{$host->id}")->assertInertia(fn (Assert $p) => $p
        ->where('booklet.trainees.0.missing', [])->where('booklet.trainees.1.missing', [sjKey()]));
    app(SeanceJournals::class)->mark($host, sjKey(), 'A', null, false, sjUser());
    expect(app(FollowUpGrid::class)->marksMany([sjPair($guest)]))->toBe([]);
});

it('reminds in the planning of the past séances whose booklet is to fill', function () {
    ['seances' => [$past, $future]] = sjGroup(['Durand'], ['2026-10-05', '2026-10-20']);
    [$user, $trainer] = spTrainer();
    Seance::query()->whereKey([$past->id, $future->id])->update(['trainer_id' => $trainer->id]);
    $url = '/mon-planning?view=month&date=2026-10-01';

    $this->actingAs($user)->get($url)->assertInertia(fn (Assert $p) => $p->where('seances.0.booklet_to_fill', true)->where('seances.1.booklet_to_fill', false));
    app(SeanceJournals::class)->saveWork($past, 'Entrées froides', [], 0, sjUser());
    $this->get($url)->assertInertia(fn (Assert $p) => $p->where('seances.0.booklet_to_fill', false));
});

it('reads the page in a fixed number of queries, whatever the group', function () {
    $count = function (int $n): int {
        ['seances' => [$seance], 'enrolments' => $enrolments] = sjGroup(array_map(fn (int $i) => "Nom{$i}", range(1, $n)));
        foreach ($enrolments as $e) {
            sjAttend($seance, $e);
        }
        app(SeanceJournals::class)->mark($seance, sjKey(), 'A', null, false, sjUser());
        $this->actingAs(sjUser());
        DB::enableQueryLog();
        DB::flushQueryLog();
        $this->getJson("/seances/{$seance->id}/livret")->assertOk();
        $n = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $n;
    };
    $count(1);

    expect($count(8))->toBe($count(2));
});
