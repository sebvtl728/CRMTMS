<?php

use App\Modules\Core\Automation\DailyAutomations;
use App\Modules\Sessions\Attendance\Closures;
use App\Modules\Sessions\Modules\SessionModule;
use App\Modules\Sessions\Modules\SessionModules;
use App\Modules\Sessions\Permissions;
use App\Modules\Sessions\Planning\GenerationRequest;
use App\Modules\Sessions\Planning\PlacementPeriods;
use App\Modules\Sessions\Planning\Seance;
use App\Modules\Sessions\Planning\SeanceBatch;
use App\Modules\Sessions\Planning\SeanceGenerator;
use App\Modules\Sessions\Planning\Seances;
use App\Modules\Sessions\Planning\SessionEnd;
use App\Modules\Sessions\Public\SentPapers;
use App\Modules\Sessions\Sessions\SessionStatus;
use App\Modules\Sessions\Sessions\TrainingSession;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

require_once __DIR__.'/Support/lot2a.php';
require_once __DIR__.'/Support/planning.php';

beforeEach(function () {
    plSetUp();
    $this->travelTo(CarbonImmutable::parse('2026-08-03 09:00', 'Europe/Paris'));
});

function seEnd(TrainingSession $session): string
{
    return TrainingSession::query()->findOrFail($session->id)->ends_on->toDateString();
}

/** A session of 21 h created without an end date. */
function seAuto(string $from = '2026-09-01', array $overrides = []): TrainingSession
{
    return plSession($from, '', $overrides);
}

/** 7 h on each day. */
function seDays(SessionModule $module, string ...$days): void
{
    foreach ($days as $day) {
        plSeance($module, $day, '09:00', '17:00', ['break_minutes' => 60]);
    }
}

function sePayload(TrainingSession $session, array $overrides = []): array
{
    return [
        'training_id' => $session->training_id, 'kind' => 'inter', 'organisation_id' => null, 'modality_id' => $session->modality_id,
        'starts_on' => $session->starts_on->toDateString(), 'ends_on' => '', 'location_kind' => 'remote', 'location_text' => null,
        'capacity' => 10, 'responsible_user_id' => null, 'status' => 'planned', 'notes' => null, ...$overrides,
    ];
}

// ---------------------------------------------------------------- end left empty

it('needs only a start date: the end is estimated at 7 h a working day', function () {
    // 21 h = 3 working days: Friday, Monday, Tuesday.
    $session = seAuto('2026-09-04');

    expect(seEnd($session))->toBe('2026-09-08')
        ->and($session->refresh()->ends_on_auto)->toBeTrue();

    $this->actingAs(plManager())->get("/sessions/{$session->id}")->assertInertia(fn ($page) => $page
        ->where('session.ends_on', '2026-09-08')->where('session.ends_on_estimated', true));
    $this->get("/sessions/{$session->id}/edit")->assertInertia(fn ($page) => $page->where('session.ends_on', ''));
});

it('keeps a typed end as typed', function () {
    $session = plSession('2026-09-01', '2026-09-30');

    expect(seEnd($session))->toBe('2026-09-30')->and($session->refresh()->ends_on_auto)->toBeFalse();
});

it('sets the end on the last séance once every hour is planned', function () {
    $session = seAuto();
    $module = plModule($session);
    seDays($module, '2026-09-01', '2026-09-10');
    // 7 h left: one working day after the last séance.
    expect(seEnd($session))->toBe('2026-09-11');

    seDays($module, '2026-09-22');
    expect(seEnd($session))->toBe('2026-09-22');

    $this->actingAs(plManager())->get("/sessions/{$session->id}")->assertInertia(fn ($page) => $page->where('session.ends_on_estimated', false));
});

it('follows a séance moved, cancelled or deleted', function () {
    $session = seAuto();
    $module = plModule($session);
    seDays($module, '2026-09-01', '2026-09-02', '2026-09-22');
    $last = Seance::query()->where('date', '2026-09-22')->sole();

    app(Seances::class)->reschedule($last, ['date' => '2026-09-15']);
    expect(seEnd($session))->toBe('2026-09-15');
    app(Seances::class)->cancel($last->refresh(), 'Formateur absent');
    expect(seEnd($session))->toBe('2026-09-03');
});

it('follows the hours of the modules', function () {
    $session = seAuto();
    $module = plModule($session);
    app(SessionModules::class)->save($session->refresh(), ['title' => 'Un', 'planned_hours' => '35'], $module);

    expect(seEnd($session))->toBe('2026-09-07');
});

it('keeps an interval module on the end of the session, without a date of its own', function () {
    $session = seAuto('2026-09-04');
    $module = SessionModule::query()->sole();
    expect($module->ends_on)->toBeNull();

    app(SessionModules::class)->save($session->refresh(), ['title' => 'À distance', 'planned_hours' => '21', 'ends_on' => '2026-10-30'], $module);
    expect(seEnd($session))->toBe('2026-10-30');
    // Settled again: the typed date of the module stays.
    app(SessionModules::class)->save($session->refresh(), ['title' => 'À distance', 'planned_hours' => '14', 'ends_on' => '2026-10-30'], $module->refresh());
    expect(seEnd($session))->toBe('2026-10-30')->and($module->refresh()->ends_on->toDateString())->toBe('2026-10-30');
});

it('goes from a typed end to an automatic one and back', function () {
    $session = plSession('2026-09-01', '2026-12-18');
    $this->actingAs(plManager())->put("/sessions/{$session->id}", sePayload($session))->assertSessionHasNoErrors();
    expect(seEnd($session))->toBe('2026-09-03')->and($session->refresh()->ends_on_auto)->toBeTrue()
        ->and(SessionModule::query()->sole()->outOfRange($session))->toBeFalse();

    // The start moves: the estimate and the module follow.
    $this->put("/sessions/{$session->id}", sePayload($session, ['starts_on' => '2026-10-01']))->assertSessionHasNoErrors();
    expect(seEnd($session))->toBe('2026-10-05')->and(SessionModule::query()->sole()->starts_on->toDateString())->toBe('2026-10-01');

    $this->put("/sessions/{$session->id}", sePayload($session, ['starts_on' => '2026-10-01', 'ends_on' => '2026-10-30']))->assertSessionHasNoErrors();
    expect(seEnd($session))->toBe('2026-10-30')->and($session->refresh()->ends_on_auto)->toBeFalse();
});

it('does not end a running session while hours are left to plan', function () {
    $session = seAuto('2026-09-01', ['status' => 'confirmed']);
    seDays(plModule($session), '2026-09-01');
    expect(seEnd($session))->toBe('2026-09-03');

    $this->travelTo(CarbonImmutable::parse('2026-09-03 07:00', 'Europe/Paris'));
    DailyAutomations::runAll(TrainingSession::today());
    inTenant(tenant());

    // 14 h left from the 4th (a Friday): the 7th.
    expect(seEnd($session))->toBe('2026-09-07')
        ->and($session->refresh()->effectiveStatus(CarbonImmutable::parse('2026-09-04', 'Europe/Paris')))->toBe(SessionStatus::Running);
});

it('lets a session followed by the month end on its estimate', function () {
    $session = seAuto();
    $this->travelTo(CarbonImmutable::parse('2026-09-03 07:00', 'Europe/Paris'));
    SessionEnd::postponeRunning(TrainingSession::today());

    expect(seEnd($session))->toBe('2026-09-03');
});

// ---------------------------------------------------------------- typed end

it('moves a typed end back when a séance goes beyond it, and says so', function () {
    $session = plSession('2026-09-01', '2026-09-30');
    $module = plModule($session);
    $this->actingAs(plManager())->post("/sessions/{$session->id}/seances", [
        'session_module_id' => $module->id, 'date' => '2026-10-02', 'starts_at' => '09:00', 'ends_at' => '12:00', 'break_minutes' => 0,
    ])->assertSessionHasNoErrors()->assertSessionHas('warning', fn (?string $w) => str_contains((string) $w, 'La fin de la session passe du 30/09/2026 au 02/10/2026'));

    expect(seEnd($session))->toBe('2026-10-02')->and($session->refresh()->ends_on_auto)->toBeFalse();
});

it('never brings a typed end forward by itself: it offers to', function () {
    $session = plSession('2026-09-01', '2026-09-30');
    seDays(plModule($session), '2026-09-01', '2026-09-02', '2026-09-03');
    expect(seEnd($session))->toBe('2026-09-30');

    $this->actingAs(plManager())->get("/sessions/{$session->id}")->assertInertia(fn ($page) => $page->where('planning.end.align_to', '2026-09-03'));
    $this->post("/sessions/{$session->id}/end/align")->assertRedirect("/sessions/{$session->id}")->assertSessionHas('status');
    expect(seEnd($session))->toBe('2026-09-03');
    $this->get("/sessions/{$session->id}")->assertInertia(fn ($page) => $page->where('planning.end.align_to', null));
});

it('does not offer to align while hours are left to plan', function () {
    $session = plSession('2026-09-01', '2026-09-30');
    seDays(plModule($session), '2026-09-01');

    $this->actingAs(plManager())->get("/sessions/{$session->id}")->assertInertia(fn ($page) => $page->where('planning.end.align_to', null));
    $this->post("/sessions/{$session->id}/end/align")->assertStatus(409);
    expect(seEnd($session))->toBe('2026-09-30');
});

it('brings a typed end shorter than the planning back to the last séance', function () {
    $session = plSession('2026-09-01', '2026-09-30');
    seDays(plModule($session), '2026-09-01', '2026-09-20');
    $this->actingAs(plManager())->put("/sessions/{$session->id}", sePayload($session, ['ends_on' => '2026-09-10']))
        ->assertSessionHas('warning', fn (?string $w) => str_contains((string) $w, '20/09/2026'));

    expect(seEnd($session))->toBe('2026-09-20');
});

it('aligns under the right on séances only', function () {
    $session = plSession();
    $this->actingAs(userWithPermissions([Permissions::SESSIONS_VIEW, Permissions::SESSIONS_UPDATE]))->post("/sessions/{$session->id}/end/align")->assertForbidden();
});

// ---------------------------------------------------------------- limits

it('refuses a séance before the start, or years after it', function () {
    $session = seAuto();
    $module = plModule($session);
    $add = fn (string $date) => fn () => plSeance($module, $date);

    expect($add('2026-08-31'))->toThrow(ValidationException::class, 'La séance ne peut pas précéder le début de la session (01/09/2026).')
        ->and($add('2062-09-02'))->toThrow(ValidationException::class, 'La séance est trop loin du début de la session (au plus tard le 01/09/2029).');
});

it('never ends a session before a placement', function () {
    $session = seAuto();
    $module = plModule($session);
    PlacementPeriods::save($session->refresh(), ['starts_on' => '2026-10-05', 'ends_on' => '2026-10-16', 'label' => 'Stage']);
    expect(seEnd($session))->toBe('2026-10-16');
    seDays($module, '2026-09-01', '2026-09-02', '2026-09-03');
    expect(seEnd($session))->toBe('2026-10-16');

    $typed = plSession('2026-09-01', '2026-09-30');
    PlacementPeriods::save($typed, ['starts_on' => '2026-09-28', 'ends_on' => '2026-10-09', 'label' => 'Stage']);
    expect(seEnd($typed))->toBe('2026-10-09');
});

it('leaves a closed month alone', function () {
    $session = seAuto();
    $module = plModule($session);
    seDays($module, '2026-09-01', '2026-09-29');
    expect(seEnd($session))->toBe('2026-09-30');
    app(Closures::class)->close($session->refresh(), '2026-09');

    // The hours fall under what is planned: the end would be the 29th.
    app(SessionModules::class)->save($session->refresh(), ['title' => 'Un', 'planned_hours' => '14'], $module);
    expect(seEnd($session))->toBe('2026-09-30');
});

// ---------------------------------------------------------------- assistant and batch

it('generates past the end of the session until the hours are reached', function () {
    $session = plSession('2026-09-01', '2026-09-02');
    $module = plModule($session);
    $request = GenerationRequest::fromInput([
        'weekdays' => [1], 'slots' => [['start' => '09:00', 'end' => '12:30', 'break_minutes' => 0]], 'from' => '2026-09-01', 'until' => 'hours',
    ], $module);
    $preview = app(SeanceGenerator::class)->preview($module, $request);
    expect($preview->reached)->toBeTrue()->and($preview->estimated_end)->toBe('2026-10-12');

    app(SeanceGenerator::class)->generate($module, $request);
    expect(seEnd($session))->toBe('2026-10-12');
});

it('settles the end once for a batch', function () {
    $session = seAuto();
    seDays(plModule($session), '2026-09-01', '2026-09-15', '2026-09-22');
    $ids = Seance::query()->where('date', '>', '2026-09-01')->pluck('id')->all();
    app(SeanceBatch::class)->cancel($session->refresh(), ['seance_ids' => $ids, 'reason' => 'Report']);

    expect(seEnd($session))->toBe('2026-09-03');
});

// ---------------------------------------------------------------- papers already sent

it('warns when papers already sent carry the old date', function () {
    SentPapers::register('test', fn (string $id): array => ['1 convention', '3 convocations']);
    $session = plSession('2026-09-01', '2026-09-30');
    $module = plModule($session);
    $post = fn (string $date) => $this->actingAs(plManager())->post("/sessions/{$session->id}/seances", [
        'session_module_id' => $module->id, 'date' => $date, 'starts_at' => '09:00', 'ends_at' => '12:00', 'break_minutes' => 0,
    ]);

    $post('2026-09-02')->assertSessionMissing('warning');
    $post('2026-10-02')->assertSessionHas('warning', fn (?string $w) => str_contains((string) $w, 'Déjà envoyés avec l\'ancienne date de fin : 1 convention, 3 convocations.'));
});
