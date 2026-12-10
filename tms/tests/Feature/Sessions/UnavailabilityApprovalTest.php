<?php

use App\Modules\Core\Access\AccessScope;
use App\Modules\Core\Access\Role;
use App\Modules\Core\Access\Scopes;
use App\Modules\Core\Audit\AuditLog;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Core\Todo\TodoSources;
use App\Modules\Core\Users\User;
use App\Modules\Sessions\Permissions;
use App\Modules\Sessions\Planning\Conflicts;
use App\Modules\Sessions\Trainers\Trainer;
use App\Modules\Sessions\Trainers\Trainers;
use App\Modules\Sessions\Trainers\TrainerUnavailability;
use App\Modules\Sessions\Trainers\UnavailabilityApprovals;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/Support/lot2a.php';
require_once __DIR__.'/Support/planning.php';

beforeEach(function () {
    plSetUp();
});

/**
 * A user of a custom role holding the validation right with $scope (null: no row, « all »), following the DAS labelled $followed.
 *
 * @param  list<string>  $followed
 */
function uaValidator(?AccessScope $scope, array $followed = []): User
{
    $user = userWithPermissions([Permissions::UNAVAILABILITIES_VALIDATE]);
    if ($scope !== null) {
        DB::table(Scopes::TABLE)->insert([
            'tenant_id' => tenant()->id, 'role_id' => $user->roles()->firstOrFail()->id,
            'permission' => Permissions::UNAVAILABILITIES_VALIDATE, 'scope' => $scope->value,
        ]);
        Scopes::forget();
    }
    foreach ($followed as $label) {
        followDas($user, crmItem(ReferenceList::Das, $label));
    }

    return $user;
}

/**
 * A trainer attached to the DAS labelled $das, with a pending unavailability (entered by himself).
 *
 * @param  list<string>  $das
 */
function uaPending(string $name, array $das = []): TrainerUnavailability
{
    $trainer = plTrainer($name);
    if ($das !== []) {
        Trainers::setDas($trainer, array_map(fn (string $l) => crmItem(ReferenceList::Das, $l)->id, $das));
    }

    return Trainers::requestUnavailability($trainer, CarbonImmutable::parse('2026-09-02 13:00', 'Europe/Paris'), CarbonImmutable::parse('2026-09-02 18:00', 'Europe/Paris'), 'Rendez-vous médical');
}

const UA_HOTEL = 'Hôtellerie-restauration';
const UA_SUPPORT = 'Métiers supports';

it('keeps an unavailability entered by the trainer in « Mon planning » pending, shown so to him', function () {
    $account = userWithRole(Role::Formateur);
    $trainer = Trainers::forUser($account) ?? throw new RuntimeException('Formateur sans fiche.');

    $this->actingAs($account)->post('/mon-planning/unavailabilities', ['starts_at' => '2027-01-05T08:00', 'ends_at' => '2027-01-05T18:00', 'reason' => 'Congés'])
        ->assertRedirect()->assertSessionHas('status', 'Indisponibilité envoyée pour validation.');
    $u = TrainerUnavailability::query()->where('trainer_id', $trainer->id)->sole();

    expect($u->status)->toBe(TrainerUnavailability::PENDING);
    $this->actingAs($account)->get('/mon-planning?date=2027-01-05')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('unavailabilities.0.status', 'pending')
        ->where('unavailabilities.0.status_label', 'En attente de validation')
        ->where('unavailabilities.0.refusal_reason', null));
});

it('approves at once an unavailability entered by a manager on the trainer page', function () {
    $trainer = plTrainer();

    $this->actingAs(userWithPermissions([Permissions::TRAINERS_MANAGE]))
        ->post("/trainers/{$trainer->id}/unavailabilities", ['starts_at' => '2027-03-29T09:00', 'ends_at' => '2027-03-29T17:30'])
        ->assertRedirect()->assertSessionHasNoErrors();

    expect(TrainerUnavailability::query()->sole()->status)->toBe(TrainerUnavailability::APPROVED);
});

it('counts only approved unavailabilities in the planning alerts and the availability', function () {
    $u = uaPending('Martin');
    $module = plModule(plSession());
    $slot = ['session_module_id' => $module->id, 'date' => '2026-09-02', 'start' => '13:30', 'end' => '17:00', 'trainer_id' => $u->trainer_id];
    $from = CarbonImmutable::parse('2026-09-02 14:00', 'Europe/Paris');
    $to = CarbonImmutable::parse('2026-09-02 15:00', 'Europe/Paris');

    expect(Conflicts::for($slot))->toBe([])
        ->and(Trainers::available($u->trainer_id, $from, $to))->toBeTrue();

    UnavailabilityApprovals::refuse($u, uaValidator(null), 'Session déjà confirmée');
    expect(Conflicts::for($slot))->toBe([])
        ->and(Trainers::available($u->trainer_id, $from, $to))->toBeTrue();

    $u->forceFill(['status' => TrainerUnavailability::PENDING, 'decided_by' => null, 'decided_at' => null, 'refusal_reason' => null])->save();
    UnavailabilityApprovals::approve($u->fresh(), uaValidator(null));
    expect(array_map(fn ($c) => $c->type, Conflicts::for($slot)))->toBe(['trainer_unavailable'])
        ->and(Trainers::available($u->trainer_id, $from, $to))->toBeFalse();
});

it('lets a DAS validator reach the trainers of any of his DAS, never those of another DAS nor without DAS', function () {
    $both = uaPending('Martin', [UA_HOTEL, UA_SUPPORT]);
    $support = uaPending('Durand', [UA_SUPPORT]);
    $none = uaPending('Petit');
    $hotel = uaValidator(AccessScope::Das, [UA_HOTEL]);

    expect(UnavailabilityApprovals::pending($hotel)->pluck('id')->all())->toBe([$both->id])
        ->and(UnavailabilityApprovals::pending(uaValidator(null))->pluck('id')->sort()->values()->all())
        ->toBe(collect([$both->id, $support->id, $none->id])->sort()->values()->all())
        ->and(UnavailabilityApprovals::pending(userWithPermissions([Permissions::TRAINERS_MANAGE]))->count())->toBe(0);

    $this->actingAs($hotel)->get('/indisponibilites')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('sessions/unavailabilities')
        ->has('unavailabilities', 1)
        ->where('unavailabilities.0.id', $both->id)
        ->where('unavailabilities.0.trainer', 'Paul Martin')
        ->where('unavailabilities.0.label', 'Du 02/09/2026 13:00 au 02/09/2026 18:00')
        ->where('unavailabilities.0.reason', 'Rendez-vous médical'));

    $this->actingAs($hotel)->post("/indisponibilites/{$support->id}/approve")->assertNotFound();
    $this->actingAs($hotel)->post("/indisponibilites/{$none->id}/approve")->assertNotFound();
    $this->actingAs($hotel)->post("/indisponibilites/{$both->id}/approve")->assertRedirect()->assertSessionHas('status', 'Indisponibilité validée.');

    expect($both->fresh()->status)->toBe(TrainerUnavailability::APPROVED)
        ->and($both->fresh()->decided_by)->toBe($hotel->id)
        ->and($both->fresh()->decided_at)->not->toBeNull()
        ->and($support->fresh()->status)->toBe(TrainerUnavailability::PENDING);
});

it('refuses with an optional reason, shown to the trainer; a decided one is never decided again', function () {
    $account = userWithRole(Role::Formateur);
    $trainer = Trainers::forUser($account) ?? throw new RuntimeException('Formateur sans fiche.');
    $u = Trainers::requestUnavailability($trainer, CarbonImmutable::parse('2027-01-05 08:00', 'Europe/Paris'), CarbonImmutable::parse('2027-01-05 18:00', 'Europe/Paris'), null);
    $validator = uaValidator(null);

    $this->actingAs($validator)->post("/indisponibilites/{$u->id}/refuse", ['reason' => str_repeat('a', 201)])->assertSessionHasErrors('reason');
    $this->actingAs($validator)->post("/indisponibilites/{$u->id}/refuse", ['reason' => 'Session déjà confirmée'])
        ->assertRedirect()->assertSessionHas('status', 'Indisponibilité refusée.');
    expect($u->fresh()->status)->toBe(TrainerUnavailability::REFUSED);

    $this->actingAs($validator)->post("/indisponibilites/{$u->id}/approve")->assertStatus(409);
    $this->actingAs($account)->get('/mon-planning?date=2027-01-05')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('unavailabilities.0.status', 'refused')
        ->where('unavailabilities.0.status_label', 'Refusée')
        ->where('unavailabilities.0.refusal_reason', 'Session déjà confirmée'));
});

it('never lets a validator decide his own unavailability', function () {
    $validator = uaValidator(null);
    $trainer = plTrainer();
    Trainers::link($trainer, $validator);
    $u = Trainers::requestUnavailability($trainer, CarbonImmutable::parse('2027-01-05 08:00', 'Europe/Paris'), CarbonImmutable::parse('2027-01-05 18:00', 'Europe/Paris'), null);

    expect(UnavailabilityApprovals::pending($validator)->count())->toBe(0);
    $this->actingAs($validator)->post("/indisponibilites/{$u->id}/approve")->assertNotFound();
});

it('refuses the validation screen to whoever lacks the right', function () {
    $u = uaPending('Martin');
    $manager = userWithPermissions([Permissions::TRAINERS_MANAGE]);

    $this->actingAs($manager)->get('/indisponibilites')->assertForbidden();
    $this->actingAs($manager)->post("/indisponibilites/{$u->id}/approve")->assertForbidden();
});

it('tells the validators in « À traiter », within their scope', function () {
    uaPending('Martin', [UA_HOTEL]);
    uaPending('Durand', [UA_SUPPORT]);
    $count = fn (User $u) => collect(TodoSources::for($u))->firstWhere('key', 'sessions.unavailabilities')['count'] ?? null;

    expect($count(uaValidator(AccessScope::Das, [UA_HOTEL])))->toBe(1)
        ->and($count(uaValidator(null)))->toBe(2)
        ->and(collect(TodoSources::for(userWithPermissions([Permissions::TRAINERS_MANAGE])))->firstWhere('key', 'sessions.unavailabilities'))->toBeNull()
        ->and(collect(TodoSources::for(uaValidator(null)))->firstWhere('key', 'sessions.unavailabilities')['url'])->toBe('/indisponibilites');
});

it('gives the right to the administrator, the direction and the Responsable DAS (his DAS), never to the assistant', function () {
    expect(Permissions::defaultsFor(Role::AdminOrganisme))->toContain(Permissions::UNAVAILABILITIES_VALIDATE)
        ->and(Permissions::defaultsFor(Role::Direction))->toContain(Permissions::UNAVAILABILITIES_VALIDATE)
        ->and(Permissions::defaultsFor(Role::ResponsableDas))->toContain(Permissions::UNAVAILABILITIES_VALIDATE)
        ->and(Permissions::defaultScopesFor(Role::ResponsableDas)[Permissions::UNAVAILABILITIES_VALIDATE])->toBe(AccessScope::Das)
        ->and(Permissions::defaultsFor(Role::Assistant))->not->toContain(Permissions::UNAVAILABILITIES_VALIDATE)
        ->and(Permissions::defaultsFor(Role::ChargeRelations))->not->toContain(Permissions::UNAVAILABILITIES_VALIDATE)
        ->and(Permissions::defaultsFor(Role::Formateur))->not->toContain(Permissions::UNAVAILABILITIES_VALIDATE);
});

it('never journals the refusal reason and clears it on anonymisation', function () {
    $u = uaPending('Martin');
    UnavailabilityApprovals::refuse($u, uaValidator(null), 'Raison personnelle');

    expect(AuditLog::query()->where('auditable_id', $u->id)->get()->toJson())->not->toContain('Raison personnelle');
    $trainer = Trainer::query()->findOrFail($u->trainer_id);
    Trainers::anonymise([$trainer->person_id]);
    expect($u->fresh()->refusal_reason)->toBeNull();
});
