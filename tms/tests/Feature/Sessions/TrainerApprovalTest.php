<?php

use App\Modules\Core\Access\AccessScope;
use App\Modules\Core\Access\Role;
use App\Modules\Core\Audit\AuditLog;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Core\Todo\TodoSources;
use App\Modules\Sessions\Permissions;
use App\Modules\Sessions\Planning\Seance;
use App\Modules\Sessions\Planning\SeanceRows;
use App\Modules\Sessions\Trainers\Trainer;
use App\Modules\Sessions\Trainers\TrainerApproval;
use App\Modules\Sessions\Trainers\Trainers;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/Support/lot2a.php';
require_once __DIR__.'/Support/planning.php';

beforeEach(function () {
    plSetUp();
    $this->travelTo(CarbonImmutable::parse('2026-09-01 08:00', 'Europe/Paris'));
});

/** Adds a trainer without account through « Ajouter un formateur », as $by. */
function approvalAdd($test, $by, string $lastName = 'Klein', string $status = 'freelance'): Trainer
{
    $test->actingAs($by)->post('/trainers', ['person' => ['last_name' => $lastName, 'first_name' => 'Sébastien'], 'status' => $status])
        ->assertRedirect()->assertSessionHasNoErrors();

    return Trainer::query()->latest('created_at')->firstOrFail();
}

function approvalDasManager(): array
{
    $das = crmItem(ReferenceList::Das, 'Métiers supports');
    $user = userWithPermissions([Permissions::TRAINERS_MANAGE]);
    DB::table('role_permission_scopes')->insert([
        'tenant_id' => tenant()->id, 'role_id' => $user->roles()->firstOrFail()->id,
        'permission' => Permissions::TRAINERS_MANAGE, 'scope' => AccessScope::Das->value,
    ]);
    followDas($user, $das);

    return [$user->fresh(), $das];
}

// ---------------------------------------------------------------- the right

it('declares « Valider les formateurs externes », scoped, for the administrator by default', function () {
    expect(Permissions::all())->toContain(Permissions::TRAINERS_APPROVE)
        ->and(Permissions::labels()[Permissions::TRAINERS_APPROVE][0])->toBe('Valider les formateurs externes')
        ->and(Permissions::scoped())->toContain(Permissions::TRAINERS_APPROVE)
        ->and(Permissions::defaultsFor(Role::AdminOrganisme))->toContain(Permissions::TRAINERS_APPROVE)
        ->and(Permissions::defaultsFor(Role::ResponsableDas))->not->toContain(Permissions::TRAINERS_APPROVE)
        ->and(Permissions::GROUPS['Formateurs et salles'])->toContain(Permissions::TRAINERS_APPROVE);
});

// ---------------------------------------------------------------- states at creation

it('puts on hold a freelance trainer added by whoever lacks the right', function () {
    [$manager] = approvalDasManager();

    $trainer = approvalAdd($this, $manager);

    expect($trainer->approval)->toBe(TrainerApproval::Pending->value)
        ->and($trainer->approved_at)->toBeNull();
    // Still listed, with his state.
    $this->actingAs($manager)->get('/trainers')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('trainers.0.approval', 'pending')
            ->where('trainers.0.approval_label', 'En attente de validation'));
});

it('approves at once a freelance trainer added by a holder of the right, and any salaried one', function () {
    $approver = userWithPermissions([Permissions::TRAINERS_MANAGE, Permissions::TRAINERS_APPROVE]);
    [$manager] = approvalDasManager();

    expect(approvalAdd($this, $approver, 'Klein')->approval)->toBe('approved')
        ->and(approvalAdd($this, $manager, 'Salarié', 'employee')->approval)->toBe('approved');
});

it('puts back on hold a salaried trainer made freelance by whoever lacks the right', function () {
    [$manager] = approvalDasManager();
    $trainer = approvalAdd($this, $manager, 'Salarié', 'employee');

    $this->actingAs($manager)->put("/trainers/{$trainer->id}", ['status' => 'freelance', 'active' => true])->assertRedirect();
    expect($trainer->refresh()->approval)->toBe('pending');
});

it('keeps the existing trainers approved', function () {
    $trainer = plTrainer('Ancien');

    expect($trainer->refresh()->approval)->toBe('approved');
});

// ---------------------------------------------------------------- blocked on the séances

it('refuses to put a trainer on hold on a séance, by hand, by the assistant or in batch', function () {
    [$manager] = approvalDasManager();
    $pending = approvalAdd($this, $manager);
    $session = plSession('2026-09-01', '2026-09-30');
    $module = plModule($session);
    $planner = plManager();
    $message = Trainers::NOT_APPROVED;

    $this->actingAs($planner)->post("/sessions/{$session->id}/seances", [
        'session_module_id' => $module->id, 'date' => '2026-09-02', 'starts_at' => '09:00', 'ends_at' => '12:00', 'trainer_id' => $pending->id,
    ])->assertSessionHasErrors(['trainer_id' => $message]);
    expect(Seance::query()->count())->toBe(0);

    $this->actingAs($planner)->post("/sessions/{$session->id}/modules/{$module->id}/seances/generate", [
        'weekdays' => [1, 2], 'slots' => [['start' => '09:00', 'end' => '12:00', 'break_minutes' => 0]],
        'from' => '2026-09-01', 'to' => '2026-09-08', 'trainer_id' => $pending->id, 'room_id' => null, 'place_text' => null,
    ])->assertSessionHasErrors(['trainer_id' => $message]);
    expect(Seance::query()->count())->toBe(0);

    $seance = plSeance($module, '2026-09-03');
    $this->actingAs($planner)->post("/sessions/{$session->id}/seances/batch", [
        'seance_ids' => [$seance->id], 'apply_trainer' => true, 'trainer_id' => $pending->id,
    ])->assertSessionHasErrors(['trainer_id' => $message]);
    expect($seance->refresh()->trainer_id)->toBeNull();

    // Not offered in the choices of the séance form.
    expect(array_column(SeanceRows::options($session)['trainers'], 'value'))->not->toContain($pending->id);
});

// ---------------------------------------------------------------- the requests

it('tells every holder of the right, within his scope, in « À traiter »', function () {
    [$manager, $das] = approvalDasManager();
    $pending = approvalAdd($this, $manager);
    Trainers::setDas($pending, [$das->id]);
    $approver = userWithPermissions([Permissions::TRAINERS_APPROVE]);
    $other = userWithPermissions([Permissions::TRAINERS_APPROVE]);
    DB::table('role_permission_scopes')->insert([
        'tenant_id' => tenant()->id, 'role_id' => $other->roles()->firstOrFail()->id,
        'permission' => Permissions::TRAINERS_APPROVE, 'scope' => AccessScope::Das->value,
    ]);
    $other = $other->fresh();

    $row = collect(TodoSources::for($approver))->firstWhere('key', 'sessions.trainers_to_approve');
    expect($row['count'])->toBe(1)->and($row['label'])->toBe('Formateurs externes à valider')->and($row['url'])->toBe('/admin/trainer-approvals')
        // A DAS he does not follow: nothing for him.
        ->and(collect(TodoSources::for($other))->firstWhere('key', 'sessions.trainers_to_approve')['count'])->toBe(0)
        ->and(collect(TodoSources::for($manager))->firstWhere('key', 'sessions.trainers_to_approve'))->toBeNull();
});

it('lists the trainers on hold in Administration to the holders of the right only', function () {
    [$manager] = approvalDasManager();
    $pending = approvalAdd($this, $manager);
    approvalAdd($this, $manager, 'Salarié', 'employee');
    $approver = userWithPermissions([Permissions::TRAINERS_APPROVE]);

    $this->actingAs($approver)->get('/admin/trainer-approvals')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('admin/trainer-approvals')
            ->has('trainers', 1)
            ->where('trainers.0.id', $pending->id)
            ->where('trainers.0.label', 'Sébastien Klein')
            ->where('trainers.0.status_label', 'Indépendant')
            ->where('trainers.0.created_by', $manager->name));
    $this->actingAs($manager)->get('/admin/trainer-approvals')->assertForbidden();
});

it('approves a trainer on hold, journaled; he may then be put on a séance', function () {
    [$manager] = approvalDasManager();
    $pending = approvalAdd($this, $manager);
    $approver = userWithPermissions([Permissions::TRAINERS_APPROVE]);

    $this->actingAs($approver)->post("/admin/trainer-approvals/{$pending->id}/approve")->assertRedirect()->assertSessionHasNoErrors();
    $pending->refresh();
    expect($pending->approval)->toBe('approved')->and($pending->approved_by)->toBe($approver->id)->and($pending->approved_at)->not->toBeNull()
        ->and(AuditLog::query()->where('auditable_id', $pending->id)->where('event', 'updated')->get()
            ->contains(fn (AuditLog $log) => ($log->new_values['approval'] ?? null) === 'approved'))->toBeTrue();

    $session = plSession('2026-09-01', '2026-09-30');
    $module = plModule($session);
    $this->actingAs(plManager())->post("/sessions/{$session->id}/seances", [
        'session_module_id' => $module->id, 'date' => '2026-09-02', 'starts_at' => '09:00', 'ends_at' => '12:00', 'trainer_id' => $pending->id,
    ])->assertSessionHasNoErrors();
    expect(Seance::query()->sole()->trainer_id)->toBe($pending->id);
});

it('refuses a trainer on hold with a reason, journaled; he stays unassignable', function () {
    [$manager] = approvalDasManager();
    $pending = approvalAdd($this, $manager);
    $approver = userWithPermissions([Permissions::TRAINERS_APPROVE]);

    $this->actingAs($approver)->post("/admin/trainer-approvals/{$pending->id}/refuse", ['reason' => ''])
        ->assertSessionHasErrors(['reason' => 'Indiquez le motif du refus.']);
    $this->actingAs($approver)->post("/admin/trainer-approvals/{$pending->id}/refuse", ['reason' => 'Pas de NDA'])->assertRedirect();
    $pending->refresh();
    expect($pending->approval)->toBe('refused')->and($pending->approval_reason)->toBe('Pas de NDA')
        ->and(AuditLog::query()->where('auditable_id', $pending->id)->get()
            ->contains(fn (AuditLog $log) => ($log->new_values['approval'] ?? null) === 'refused'))->toBeTrue();

    // Decided: neither twice nor out of the list.
    $this->actingAs($approver)->post("/admin/trainer-approvals/{$pending->id}/approve")->assertStatus(409);
    $this->actingAs($approver)->get('/admin/trainer-approvals')->assertInertia(fn (Assert $page) => $page->has('trainers', 0));
    $this->actingAs($manager)->get("/trainers/{$pending->id}")->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('trainer.approval', 'refused')->where('trainer.approval_reason', 'Pas de NDA'));
});

it('never lets an approver of « Ses DAS » decide a trainer of another DAS', function () {
    [$manager, $das] = approvalDasManager();
    $pending = approvalAdd($this, $manager);
    Trainers::setDas($pending, [$das->id]);
    $other = userWithPermissions([Permissions::TRAINERS_APPROVE]);
    DB::table('role_permission_scopes')->insert([
        'tenant_id' => tenant()->id, 'role_id' => $other->roles()->firstOrFail()->id,
        'permission' => Permissions::TRAINERS_APPROVE, 'scope' => AccessScope::Das->value,
    ]);

    $this->actingAs($other->fresh())->post("/admin/trainer-approvals/{$pending->id}/approve")->assertNotFound();
    expect($pending->refresh()->approval)->toBe('pending');
});
