<?php

use App\Modules\Core\Access\AccessScope;
use App\Modules\Core\Access\Role;
use App\Modules\Core\Users\User;
use App\Modules\Sessions\Enrolments\Enrolment;
use App\Modules\Sessions\Permissions;
use App\Modules\Sessions\Planning\Seance;
use App\Modules\Sessions\Sessions\TrainingSession;
use App\Modules\Sessions\Trainers\Trainer;
use App\Modules\Sessions\Trainers\Trainers;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/Support/lot2a.php';
require_once __DIR__.'/Support/planning.php';
require_once __DIR__.'/Support/attendance.php';
require_once __DIR__.'/Support/signing.php';

beforeEach(function () {
    plSetUp();
    sgNow('2026-09-15 12:00');
});

afterEach(fn () => CarbonImmutable::setTestNow());

/**
 * A trainer user with a past séance (8th) and a future one (20th) of his in a session, Léa enrolled.
 *
 * @return array{user: User, trainer: Trainer, session: TrainingSession, past: Model, lea: Enrolment}
 */
function mpSetUp(): array
{
    $user = userWithRole(Role::Formateur);
    $trainer = Trainers::forUser($user) ?? Trainers::ensureForUser($user);
    $session = plSession();
    $module = plModule($session);
    $past = plSeance($module, '2026-09-08', '09:00', '12:00', ['trainer_id' => $trainer->id]);
    plSeance($module, '2026-09-20', '09:00', '12:00', ['trainer_id' => $trainer->id]);

    return ['user' => $user, 'trainer' => $trainer, 'session' => $session, 'past' => $past, 'lea' => atEnrol($session, 'Durand')];
}

it('lists his learners for a pure trainer', function () {
    ['user' => $user, 'lea' => $lea] = mpSetUp();

    $this->actingAs($user)->get('/mes-apprenants')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('sessions/my-learners')
            ->where('filter', 'en-cours')->where('total', 1)->has('rows', 1)
            ->where('rows.0.enrolment_id', $lea->id)->where('rows.0.suivi_href', "/mes-apprenants/{$lea->id}"));

    $this->get('/mes-apprenants?filtre=a-venir')->assertInertia(fn (Assert $page) => $page->where('filter', 'a-venir')->where('total', 0));
    $this->get('/mes-apprenants?filtre=terminees&q=dur')->assertInertia(fn (Assert $page) => $page->where('filter', 'terminees')->where('search', 'dur'));
});

it('answers 404 without a trainer link or right', function () {
    mpSetUp();
    $noTrainer = userWithRole(Role::Formateur);
    Trainer::query()->where('user_id', $noTrainer->id)->forceDelete();
    $noRight = l2User([Permissions::SESSIONS_VIEW => AccessScope::All]);
    Trainers::ensureForUser($noRight);

    foreach ([$noTrainer, $noRight] as $user) {
        $this->actingAs($user)->get('/mes-apprenants')->assertNotFound();
        $this->get('/mes-apprenants/'.Str::uuid())->assertNotFound();
    }
});

it('opens the trainer follow-up and 404s outside his sessions', function () {
    ['user' => $user, 'lea' => $lea] = mpSetUp();
    $elsewhere = atEnrol(plSession('2026-10-01', '2026-10-31'), 'Martin');

    $this->actingAs($user)->get("/mes-apprenants/{$lea->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('sessions/sessions/enrolment-follow-up')
            ->where('back', '/mes-apprenants')
            ->where('trainee.label', fn ($label) => str_contains((string) $label, 'Durand'))
            ->where('breadcrumbs.0.href', '/mes-apprenants')
            ->where('breadcrumbs.0.title', 'Mes apprenants')
            ->where('breadcrumbs.1.title', fn ($t) => str_starts_with((string) $t, 'Suivi de '))
            ->where('follow_up.session.href', null)
            ->has('follow_up.seances', 2));

    $this->get("/mes-apprenants/{$elsewhere->id}")->assertNotFound();
    $lea->forceFill(['status' => 'waitlisted', 'waitlist_position' => 1])->save();
    $this->get("/mes-apprenants/{$lea->id}")->assertNotFound();
});

it('serves the trainer mode to a manager who teaches', function () {
    ['lea' => $lea, 'session' => $session] = mpSetUp();
    $manager = userWithPermissions([
        Permissions::SESSIONS_VIEW, Permissions::SESSIONS_UPDATE, Permissions::SEANCES_VIEW, Permissions::SEANCES_MANAGE,
        Permissions::ATTENDANCE_MANAGE, Permissions::ATTENDANCE_CLOSE,
    ]);
    $mine = Trainers::forUser($manager) ?? Trainers::ensureForUser($manager);
    Seance::query()->where('training_session_id', $session->id)->update(['trainer_id' => $mine->id]);

    $this->actingAs($manager)->get("/mes-apprenants/{$lea->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->missing('follow_up.email')->missing('follow_up.planning_enrolment_id')
            ->where('follow_up.session.href', null));
});

it('shares my_learners in the menu props', function () {
    ['user' => $user] = mpSetUp();
    $other = userWithRole(Role::Formateur);
    Trainer::query()->where('user_id', $other->id)->forceDelete();

    $this->actingAs($user)->get('/mes-apprenants')->assertInertia(fn (Assert $page) => $page->where('auth.my_learners', true));
    $this->actingAs($other)->get('/settings/profile')->assertInertia(fn (Assert $page) => $page->where('auth.my_learners', false));
});

it('records attendance of his séance from the follow-up', function () {
    ['user' => $user, 'past' => $past, 'lea' => $lea, 'session' => $session] = mpSetUp();
    $others = plSeance(plModule($session), '2026-09-09', '09:00', '12:00', ['trainer_id' => plTrainer('Autre')->id]);

    $this->actingAs($user)->postJson("/seances/{$past->id}/attendance", ['enrolment_id' => $lea->id, 'status' => 'present'])->assertOk();
    $this->postJson("/seances/{$others->id}/attendance", ['enrolment_id' => $lea->id, 'status' => 'present'])->assertStatus(404);

    $this->get("/mes-apprenants/{$lea->id}")->assertInertia(fn (Assert $page) => $page
        ->where('follow_up.seances.0.attendance.status', 'present')->where('follow_up.seances.0.can_record', true));
});
