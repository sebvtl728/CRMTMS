<?php

use App\Exceptions\UserFacingHttpException;
use App\Modules\Core\References\ReferenceItem;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Crm\Organisations\Organisation;
use App\Modules\Sessions\Booklets\BookletProfile;
use App\Modules\Sessions\Booklets\PlacementPages;
use App\Modules\Sessions\Enrolments\Enrolment;
use App\Modules\Sessions\Enrolments\EnrolmentStatus;
use App\Modules\Sessions\Planning\EnrolmentAdjustment;
use App\Modules\Sessions\Planning\IndividualAgenda;
use App\Modules\Sessions\Planning\PlacementPeriod;
use App\Modules\Sessions\Planning\PlacementPeriodHost;
use App\Modules\Sessions\Planning\PlacementPeriods;
use App\Modules\Sessions\Planning\PlanningPeriod;
use App\Modules\Sessions\Planning\QuotePlanning;
use App\Modules\Sessions\Planning\SessionEnd;
use App\Modules\Sessions\Planning\TraineePlanning;
use App\Modules\Sessions\Sessions\SessionWriter;
use App\Modules\Sessions\Sessions\TrainingSession;
use App\Modules\Sessions\Summary\SessionChecklist;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/Support/lot2a.php';
require_once __DIR__.'/Support/planning.php';

beforeEach(function () {
    plSetUp();
});

/** @return array{0: TrainingSession, 1: Enrolment, 2: Enrolment} */
function ipSession(): array
{
    $session = plSession();
    $dossier = l2Dossier();

    return [$session, l2Enrol($dossier, $session, makePerson('Durand')), l2Enrol($dossier, $session, makePerson('Petit'))];
}

function ipStage(TrainingSession $session, Enrolment $enrolment, string $from = '2026-09-21', string $to = '2026-09-25', array $extra = []): PlacementPeriod
{
    return PlacementPeriods::saveIndividual($session, $enrolment, ['label' => 'Stage 2', 'starts_on' => $from, 'ends_on' => $to, ...$extra]);
}

it('gives one trainee an extra placement with its own entreprise and tutor', function () {
    [$session, $durand] = ipSession();
    $host = Organisation::query()->create(['name' => 'Brasserie du Port']);
    $tutor = makePerson('Tuteur');
    $manager = plManager();

    $this->actingAs($manager)->post("/sessions/{$session->id}/inscriptions/{$durand->id}/stages", [
        'label' => ' Stage 2 ', 'starts_on' => '2026-09-21', 'ends_on' => '2026-09-25', 'organisation_id' => $host->id, 'tutor_person_id' => $tutor->id,
    ])->assertRedirect("/sessions/{$session->id}")->assertSessionHasNoErrors()->assertSessionHas('status', 'Stage ajouté.');
    $period = PlacementPeriod::query()->sole();
    $stay = $period->hosts()->sole();
    expect($period->enrolment_id)->toBe($durand->id)->and($period->label)->toBe('Stage 2')->and($period->isIndividual())->toBeTrue()
        ->and($stay->enrolment_id)->toBe($durand->id)->and($stay->organisation_id)->toBe($host->id)
        ->and($stay->tutor_person_id)->toBe($tutor->id)->and($stay->starts_on)->toBeNull();

    $this->actingAs($manager)->put("/sessions/{$session->id}/stages/{$period->id}", [
        'label' => 'Stage 2', 'starts_on' => '2026-09-22', 'ends_on' => '2026-09-29', 'organisation_id' => '', 'tutor_person_id' => '',
    ])->assertRedirect()->assertSessionHasNoErrors()->assertSessionHas('status', 'Stage enregistré.');
    expect($period->refresh()->ends_on->toDateString())->toBe('2026-09-29')
        ->and($period->hosts()->sole()->organisation_id)->toBeNull()
        ->and(PlacementPeriods::datesFor($period, $durand->id))->toBe(['from' => '2026-09-22', 'to' => '2026-09-29']);

    $this->actingAs($manager)->delete("/sessions/{$session->id}/placements/{$period->id}")->assertRedirect()->assertSessionHas('status', 'Période de stage supprimée.');
    expect(PlacementPeriod::query()->count())->toBe(0)->and(PlacementPeriodHost::query()->count())->toBe(0);
});

it('validates an extra placement like a period and its host like a placement', function () {
    [$session, $durand] = ipSession();
    $url = "/sessions/{$session->id}/inscriptions/{$durand->id}/stages";
    $manager = plManager();

    $this->actingAs($manager)->post($url, ['label' => '', 'starts_on' => '', 'ends_on' => ''])->assertSessionHasErrors([
        'starts_on' => 'Indiquez la date de début.',
        'ends_on' => 'Indiquez la date de fin.',
        'label' => 'Indiquez l\'intitulé du stage.',
    ]);
    $this->actingAs($manager)->post($url, ['label' => 'Stage', 'starts_on' => '2026-08-21', 'ends_on' => '2026-09-02'])
        ->assertSessionHasErrors(['starts_on' => 'Le stage ne peut pas précéder le début de la session (01/09/2026).']);
    $this->actingAs($manager)->post($url, [
        'label' => 'Stage', 'starts_on' => '2026-09-21', 'ends_on' => '2026-09-25',
        'organisation_id' => '0190a1b2-0000-7000-8000-000000000000', 'tutor_person_id' => '0190a1b2-0000-7000-8000-000000000001',
    ])->assertSessionHasErrors(['organisation_id' => 'Entreprise introuvable.', 'tutor_person_id' => 'Personne introuvable.']);
    expect(PlacementPeriod::query()->count())->toBe(0);
});

it('refuses an extra placement for an enrolment of another session (404), cancelled or waitlisted (422)', function () {
    [$session, $durand] = ipSession();
    $manager = plManager();
    $data = ['label' => 'Stage', 'starts_on' => '2026-09-21', 'ends_on' => '2026-09-25'];

    $stranger = l2Enrol(l2Dossier(), plSession(), makePerson('Autre'));
    $this->actingAs($manager)->post("/sessions/{$session->id}/inscriptions/{$stranger->id}/stages", $data)->assertNotFound();

    Enrolment::query()->whereKey($durand->id)->update(['status' => EnrolmentStatus::Cancelled->value]);
    $this->actingAs($manager)->post("/sessions/{$session->id}/inscriptions/{$durand->id}/stages", $data)
        ->assertSessionHasErrors(['enrolment' => 'Ce stagiaire n\'est plus inscrit à la session.']);
    Enrolment::query()->whereKey($durand->id)->update(['status' => EnrolmentStatus::Waitlisted->value, 'waitlist_position' => 1]);
    $this->actingAs($manager)->post("/sessions/{$session->id}/inscriptions/{$durand->id}/stages", $data)
        ->assertSessionHasErrors(['enrolment' => 'Ce stagiaire n\'est plus inscrit à la session.']);
    expect(PlacementPeriod::query()->count())->toBe(0);
});

it('changes no extra placement of a cancelled session (409)', function () {
    [$session, $durand] = ipSession();
    $period = ipStage($session, $durand);
    app(SessionWriter::class)->cancel($session, ReferenceItem::query()->where('list', ReferenceList::CancelReason)->value('id'));
    $session->refresh();

    expect(fn () => ipStage($session, $durand))->toThrow(UserFacingHttpException::class)
        ->and(fn () => PlacementPeriods::saveIndividual($session, $durand, ['label' => 'X', 'starts_on' => '2026-09-21', 'ends_on' => '2026-09-22'], $period))->toThrow(UserFacingHttpException::class)
        ->and(fn () => PlacementPeriods::exemptIndividual($period))->toThrow(UserFacingHttpException::class);
    expect(PlacementPeriod::query()->count())->toBe(1);
});

it('keeps an extra placement off the common placement routes (409)', function () {
    [$session, $durand, $petit] = ipSession();
    $period = ipStage($session, $durand);
    $manager = plManager();
    $base = "/sessions/{$session->id}/placements/{$period->id}";

    $this->actingAs($manager)->put($base, ['label' => 'X', 'starts_on' => '2026-09-21', 'ends_on' => '2026-09-25'])->assertStatus(409);
    $this->actingAs($manager)->put("$base/hosts/{$petit->id}", ['organisation_id' => ''])->assertStatus(409);
    $this->actingAs($manager)->post("$base/cancel-seances")->assertStatus(409);
    $this->actingAs($manager)->post("$base/hosts/{$durand->id}/exempt-seances")->assertStatus(409);
    // And a common period is not one of the routes of an extra placement.
    $common = PlacementPeriods::save($session, ['label' => 'Commun', 'starts_on' => '2026-09-14', 'ends_on' => '2026-09-18']);
    $this->actingAs($manager)->put("/sessions/{$session->id}/stages/{$common->id}", ['label' => 'X', 'starts_on' => '2026-09-14', 'ends_on' => '2026-09-18'])->assertNotFound();
    expect(PlacementPeriodHost::query()->count())->toBe(1);
});

it('exempts only its trainee from the séances during an extra placement', function () {
    [$session, $durand, $petit] = ipSession();
    $module = plModule($session);
    $first = plSeance($module, '2026-09-22');
    $second = plSeance($module, '2026-09-23');
    plSeance($module, '2026-09-28');
    $period = ipStage($session, $durand);

    $this->actingAs(plManager())->post("/sessions/{$session->id}/stages/{$period->id}/exempt-seances")
        ->assertRedirect()->assertSessionHas('status', 'Durand dispensé de 2 séances pendant son stage.');
    expect(EnrolmentAdjustment::query()->where('enrolment_id', $durand->id)->where('kind', EnrolmentAdjustment::EXEMPT_SEANCE)->pluck('seance_id')->sort()->values()->all())
        ->toBe(collect([$first->id, $second->id])->sort()->values()->all())
        ->and(EnrolmentAdjustment::query()->where('enrolment_id', $petit->id)->count())->toBe(0);
});

it('moves the session end when an extra placement goes beyond it', function () {
    [$session, $durand] = ipSession();
    ipStage($session, $durand, '2026-09-28', '2026-10-09');

    expect($session->refresh()->ends_on->toDateString())->toBe('2026-10-09');
});

it('never offers to cancel group séances for an extra placement and keeps it off the quote planning and the group calendar', function () {
    [$session, $durand] = ipSession();
    $module = plModule($session);
    plSeance($module, '2026-09-22');
    $common = PlacementPeriods::save($session, ['label' => 'Commun', 'starts_on' => '2026-09-14', 'ends_on' => '2026-09-15']);
    $period = ipStage($session, $durand);

    fakeQuoteGotenberg();
    app(QuotePlanning::class)->planning($session->id);
    Http::assertSent(fn ($request) => str_contains($request->body(), 'Commun') && ! str_contains($request->body(), 'Stage 2'));
    expect(PlacementPeriods::seancesDuring($period))->toHaveCount(0);
    $this->actingAs(plManager())->get("/sessions/{$session->id}")->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has("planning.calendar.placement_days.{$common->id}")
        ->missing("planning.calendar.placement_days.{$period->id}"));
});

it('shows an extra placement in its trainee planning and booklet only', function () {
    [$session, $durand, $petit] = ipSession();
    $host = Organisation::query()->create(['name' => 'Brasserie du Port']);
    PlacementPeriods::save($session, ['label' => 'Commun', 'starts_on' => '2026-09-14', 'ends_on' => '2026-09-15']);
    ipStage($session, $durand, extra: ['organisation_id' => $host->id]);
    $month = PlanningPeriod::of('month', CarbonImmutable::parse('2026-09-15'));
    $labels = fn (array $rows) => array_column($rows, 'label');

    expect($labels(IndividualAgenda::of($durand, $month, plManager())['placements']))->toBe(['Commun', 'Stage 2'])
        ->and($labels(IndividualAgenda::of($petit, $month, plManager())['placements']))->toBe(['Commun'])
        ->and($labels(PlacementPages::of($durand->dossier_id, $durand->person_id)))->toBe(['Commun', 'Stage 2'])
        ->and(collect(PlacementPages::of($durand->dossier_id, $durand->person_id))->firstWhere('label', 'Stage 2')['host'])->toBe('Brasserie du Port')
        ->and($labels(PlacementPages::of($petit->dossier_id, $petit->person_id)))->toBe(['Commun']);
    $lines = TraineePlanning::details(collect([$durand->refresh(), $petit->refresh()]), CarbonImmutable::parse('2026-09-01'));
    expect(json_encode($lines[$durand->id] ?? []))->toContain('Stage 2')
        ->and(json_encode($lines[$petit->id] ?? []))->not->toContain('Stage 2');
});

it('opens the placement booklet only for the trainee of an extra placement when the session has no common one', function () {
    [$session, $durand, $petit] = ipSession();
    ipStage($session, $durand);

    expect(BookletProfile::of($durand->dossier_id, $durand->person_id)['placement'])->toBeTrue()
        ->and(BookletProfile::of($petit->dossier_id, $petit->person_id)['placement'])->toBeFalse();
});

it('counts an extra placement without entreprise in the session checklist of its trainee only', function () {
    [$session, $durand, $petit] = ipSession();
    $host = Organisation::query()->create(['name' => 'Brasserie du Port']);
    $common = PlacementPeriods::save($session, ['label' => 'Commun', 'starts_on' => '2026-09-14', 'ends_on' => '2026-09-15']);
    PlacementPeriods::setHost($common, $durand, ['organisation_id' => $host->id]);
    PlacementPeriods::setHost($common, $petit, ['organisation_id' => $host->id]);
    ipStage($session, $durand);

    $card = collect(SessionChecklist::for($session->refresh(), plManager()))->firstWhere('key', 'placements');
    expect($card->value)->toBe('1');
});

it('lists the extra placements of each trainee in the planning tab, cancelled enrolments left out', function () {
    [$session, $durand, $petit] = ipSession();
    $module = plModule($session);
    plSeance($module, '2026-09-22');
    plSeance($module, '2026-09-23');
    PlacementPeriods::save($session, ['label' => 'Commun', 'starts_on' => '2026-09-14', 'ends_on' => '2026-09-15']);
    $period = ipStage($session, $durand);
    $manager = plManager();
    $row = fn (array $rows, string $id) => collect($rows)->firstWhere('enrolment_id', $id);

    $this->actingAs($manager)->get("/sessions/{$session->id}")->assertInertia(fn (Assert $p) => $p
        ->has('planning.placements', 1)
        ->where('planning.placements.0.trainees', fn ($rows) => $row($rows->all(), $durand->id)['extra'][0]['label'] === 'Stage 2'
            && $row($rows->all(), $durand->id)['extra'][0]['seances_during'] === 2
            && $row($rows->all(), $petit->id)['extra'] === [])
        ->where('planning.individual_placements', []));

    Enrolment::query()->whereKey($durand->id)->update(['status' => EnrolmentStatus::Cancelled->value]);
    $this->actingAs($manager)->get("/sessions/{$session->id}")->assertInertia(fn (Assert $p) => $p
        ->where('planning.placements.0.trainees', fn ($rows) => $row($rows->all(), $durand->id) === null));
    $this->actingAs($manager)->delete("/sessions/{$session->id}/placements/{$period->id}")->assertRedirect()->assertSessionHasNoErrors();
    expect(PlacementPeriod::query()->whereKey($period->id)->exists())->toBeFalse();
});

it('lists only the trainees with extra placements when the session has no common period, offering every trainee to add one', function () {
    [$session, $durand, $petit] = ipSession();
    $manager = plManager();

    $this->actingAs($manager)->get("/sessions/{$session->id}")->assertInertia(fn (Assert $p) => $p
        ->where('planning.individual_placements', [])
        ->has('planning.placement_trainees', 2));

    ipStage($session, $durand);
    $this->actingAs($manager)->get("/sessions/{$session->id}")->assertInertia(fn (Assert $p) => $p
        ->where('planning.placements', [])
        ->has('planning.individual_placements', 1)
        ->where('planning.individual_placements.0.enrolment_id', $durand->id)
        ->where('planning.individual_placements.0.extra.0.label', 'Stage 2')
        ->where('planning.placement_trainees', fn ($rows) => collect($rows)->pluck('value')->sort()->values()->all() === collect([$durand->id, $petit->id])->sort()->values()->all()));
});

it('stops moving the session end for the stage of a trainee who left', function () {
    $session = plSession('2026-09-01', '');
    $dossier = l2Dossier();
    $durand = l2Enrol($dossier, $session, makePerson('Durand'));
    $module = plModule($session);
    foreach (['2026-09-01', '2026-09-02', '2026-09-03'] as $day) {
        plSeance($module, $day, '09:00', '17:00', ['break_minutes' => 60]);
    }
    expect($session->refresh()->ends_on->toDateString())->toBe('2026-09-03');

    $period = ipStage($session->refresh(), $durand);
    expect($session->refresh()->ends_on->toDateString())->toBe('2026-09-25');

    Enrolment::query()->whereKey($durand->id)->update(['status' => EnrolmentStatus::Cancelled->value]);
    SessionEnd::settle($session->refresh());
    expect($session->refresh()->ends_on->toDateString())->toBe('2026-09-03')
        ->and(PlacementPeriod::query()->whereKey($period->id)->exists())->toBeTrue();
    // Its checklist card counts no stage left.
    expect(collect(SessionChecklist::for($session, plManager()))->firstWhere('key', 'placements')->state)->toBe('na');
});

it('reads the planning tab in a number of queries independent of the extra placements', function () {
    $count = function (int $trainees): int {
        $session = plSession();
        $dossier = l2Dossier();
        PlacementPeriods::save($session, ['label' => 'Commun', 'starts_on' => '2026-09-14', 'ends_on' => '2026-09-15']);
        for ($i = 0; $i < $trainees; $i++) {
            ipStage($session, l2Enrol($dossier, $session, makePerson('Nom'.$i)), extra: ['organisation_id' => Organisation::query()->create(['name' => 'E'.$i])->id]);
        }
        DB::flushQueryLog();
        DB::enableQueryLog();
        PlacementPeriods::rows($session);
        $n = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $n;
    };

    expect($count(5))->toBe($count(1));
});
