<?php

use App\Exceptions\UserFacingHttpException;
use App\Modules\Core\Companies\Company;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Core\Trash\TrashList;
use App\Modules\Core\Trash\TrashRetention;
use App\Modules\Core\Trash\TrashSources;
use App\Modules\Crm\Organisations\Organisation;
use App\Modules\Sessions\Attendance\Closures;
use App\Modules\Sessions\Booklets\FollowUpVisit;
use App\Modules\Sessions\Dossiers\Dossier;
use App\Modules\Sessions\Dossiers\DossierWriter;
use App\Modules\Sessions\Modules\SessionModule;
use App\Modules\Sessions\Modules\SessionModules;
use App\Modules\Sessions\Notes\SessionNote;
use App\Modules\Sessions\Notes\SessionTask;
use App\Modules\Sessions\Planning\Events\SeanceChanged;
use App\Modules\Sessions\Planning\Seance;
use App\Modules\Sessions\Planning\Seances;
use App\Modules\Sessions\Public\DossierRestoreGuards;
use App\Modules\Sessions\Resources\Room;
use App\Modules\Sessions\Sessions\SessionWriter;
use App\Modules\Sessions\Sessions\TrainingSession;
use App\Modules\Sessions\Trainers\Trainer;
use Carbon\CarbonImmutable;

require_once __DIR__.'/../Support/lot2a.php';
require_once __DIR__.'/../Support/planning.php';

beforeEach(function () {
    plSetUp();
    $this->admin = admin(twoFactor: true);
    $this->actingAs($this->admin);
});

function stRestore(string $key, string $id): ?string
{
    return (TrashSources::get($key)->restore)($id, test()->admin);
}

function stRefusal(string $key, string $id): string
{
    try {
        stRestore($key, $id);
    } catch (UserFacingHttpException $e) {
        expect($e->getStatusCode())->toBe(409);

        return $e->getMessage();
    }
    throw new RuntimeException('No refusal.');
}

/** @return list<array<string, mixed>> */
function stRows(string $key): array
{
    return app(TrashList::class)->page($key, null, null, null)['rows'];
}

/** A dossier made from an accepted quote of $org (DossierWriter, origin quote_id). */
function stDossierFromQuote(Organisation $org, string $quoteId): Dossier
{
    $training = l2Training();

    return app(DossierWriter::class)->create([
        'company_id' => (Company::query()->where('is_default', true)->first() ?? Company::factory()->default()->create())->id,
        'account_organisation_id' => $org->id,
        'das_id' => $training->das_id,
        'lines' => [['kind' => 'training', 'training_id' => $training->id, 'label' => $training->title, 'quantity' => '1',
            'unit' => 'forfait', 'unit_price' => '1000', 'discount_percent' => '', 'pricing_mode' => 'per_trainee']],
    ], ['quote_id' => $quoteId]);
}

it('lists and restores a session through the existing writer', function () {
    $session = plSession();
    app(SessionWriter::class)->trash($session);

    $row = stRows('sessions.session')[0];
    expect($row['title'])->toBe("HACCP 3 jours ({$session->number})")
        ->and($row['view_url'])->toBe(route('sessions.show', $session->id));

    expect(stRestore('sessions.session', $session->id))->toBe(route('sessions.show', $session->id))
        ->and(TrainingSession::query()->find($session->id))->not->toBeNull();
});

it('a new dossier can be created from a quote whose dossier is trashed', function () {
    $org = Organisation::query()->create(['name' => 'Hôtel du Parc']);
    $quote = makeQuote(makeOpportunity($org));
    $old = stDossierFromQuote($org, $quote->id);
    app(DossierWriter::class)->trash($old);

    $new = stDossierFromQuote($org, $quote->id);

    expect($new->quote_id)->toBe($quote->id);
});

it('restoring that old dossier is then refused', function () {
    $org = Organisation::query()->create(['name' => 'Hôtel du Parc']);
    $quote = makeQuote(makeOpportunity($org));
    $old = stDossierFromQuote($org, $quote->id);
    app(DossierWriter::class)->trash($old);
    stDossierFromQuote($org, $quote->id);

    expect(stRefusal('sessions.dossier', $old->id))->toBe('Un autre dossier a été créé depuis ce devis : il ne peut pas y en avoir deux.')
        ->and(Dossier::query()->find($old->id))->toBeNull();
});

it('refuses a dossier under a trashed contractant, or that a module refuses, then restores it', function () {
    $org = Organisation::query()->create(['name' => 'Hôtel du Parc']);
    $dossier = l2Dossier($org);
    app(DossierWriter::class)->trash($dossier);
    $org->delete();

    expect(stRefusal('sessions.dossier', $dossier->id))->toBe('Restaurez d\'abord l\'entreprise « Hôtel du Parc » (Administration › Corbeille).');

    $org->restore();
    DossierRestoreGuards::register('test', fn (string $id) => $id === $dossier->id ? 'Restaurez d\'abord la candidature (Administration › Corbeille).' : null);
    expect(stRefusal('sessions.dossier', $dossier->id))->toBe('Restaurez d\'abord la candidature (Administration › Corbeille).');

    DossierRestoreGuards::register('test', fn () => null);
    expect(stRestore('sessions.dossier', $dossier->id))->toBe(route('dossiers.show', $dossier->id))
        ->and(Dossier::query()->find($dossier->id))->not->toBeNull();
});

it('refuses a module of a trashed session, then restores it with the session hours', function () {
    $session = plSession();
    $module = SessionModule::query()->create(['training_session_id' => $session->id, 'position' => 2, 'title' => 'Pratique', 'planned_minutes' => 420, 'dating_mode' => 'interval']);
    app(SessionModules::class)->delete($module);
    $hours = $session->fresh()->planned_hours;
    app(SessionWriter::class)->trash($session);

    expect(stRefusal('sessions.module', $module->id))->toStartWith('Restaurez d\'abord la session « ');

    app(SessionWriter::class)->restore($session);
    stRestore('sessions.module', $module->id);
    expect(SessionModule::query()->find($module->id))->not->toBeNull()
        ->and((float) $session->fresh()->planned_hours)->toBe((float) $hours + 7.0);
});

it('restoring a séance reruns the schedule hooks', function () {
    $seance = plSeance(plModule(plSession()), '2026-09-02');
    app(Seances::class)->delete($seance);
    $kinds = [];
    Seances::onScheduleChange('test.spy', function (Seance $s, string $kind) use (&$kinds, $seance): void {
        if ($s->id === $seance->id) {
            $kinds[] = $kind;
        }
    });

    stRestore('sessions.seance', $seance->id);

    expect($kinds)->toBe([SeanceChanged::RESCHEDULED])
        ->and(Seance::query()->find($seance->id))->not->toBeNull();
});

it('restoring a séance in a closed month is refused', function () {
    $session = plSession('2026-09-01', '2026-10-31');
    $seance = plSeance(plModule($session), '2026-09-02');
    app(Seances::class)->delete($seance);
    app(Closures::class)->close($session, '2026-09');

    expect(fn () => stRestore('sessions.seance', $seance->id))->toThrow(UserFacingHttpException::class);
    expect(Seance::query()->find($seance->id))->toBeNull();
});

it('restoring a séance whose slot is taken is a 409', function () {
    $module = plModule(plSession());
    $seance = plSeance($module, '2026-09-02', '09:00', '12:00');
    app(Seances::class)->delete($seance);
    plSeance($module, '2026-09-02', '09:00', '11:00');

    expect(stRefusal('sessions.seance', $seance->id))->toBe('Une autre séance occupe déjà ce créneau.');
});

it('refuses a note or a task of a trashed session', function () {
    $session = plSession();
    $note = SessionNote::query()->create(['training_session_id' => $session->id, 'body' => 'Prévoir les tenues.']);
    $task = SessionTask::query()->create(['training_session_id' => $session->id, 'title' => 'Réserver la salle']);
    $note->delete();
    $task->delete();
    app(SessionWriter::class)->trash($session);

    expect(stRefusal('sessions.note', $note->id))->toStartWith('Restaurez d\'abord la session « ')
        ->and(stRefusal('sessions.task', $task->id))->toStartWith('Restaurez d\'abord la session « ');

    app(SessionWriter::class)->restore($session);
    stRestore('sessions.note', $note->id);
    stRestore('sessions.task', $task->id);
    expect(SessionNote::query()->find($note->id))->not->toBeNull()
        ->and(SessionTask::query()->find($task->id))->not->toBeNull();
});

it('refuses a visit of a trashed dossier', function () {
    $dossier = l2Dossier();
    $visit = FollowUpVisit::query()->create(['dossier_id' => $dossier->id, 'person_id' => makePerson('Durand')->id, 'visited_on' => '2026-11-10']);
    $visit->delete();
    app(DossierWriter::class)->trash($dossier);

    expect(stRefusal('sessions.visit', $visit->id))->toBe("Restaurez d'abord le dossier « {$dossier->number} » (Administration › Corbeille).");
});

it('restores a room', function () {
    $room = plRoom('Salle bleue');
    $room->delete();

    expect(array_column(stRows('sessions.room'), 'title'))->toBe(['Salle bleue']);
    stRestore('sessions.room', $room->id);
    expect(Room::query()->find($room->id))->not->toBeNull();
});

it('a trainer restore refused when the person is already a trainer', function () {
    $trainer = plTrainer('Martin');
    $trainer->delete();
    Trainer::query()->create(['person_id' => $trainer->person_id, 'status' => 'employee']);

    expect(stRows('sessions.trainer')[0]['detail'])->toBe('Le lien au compte utilisateur est à refaire sur la fiche du formateur.')
        ->and(stRefusal('sessions.trainer', $trainer->id))->toBe('Cette personne est déjà formateur : la fiche ne peut pas être restaurée en double.');
});

it('a 13-month-old trashed session is never purged, old notes, tasks, rooms and séances are', function () {
    $session = plSession();
    $module = plModule($session);
    $seance = plSeance($module, '2026-09-02');
    app(Seances::class)->delete($seance);
    $note = SessionNote::query()->create(['training_session_id' => $session->id, 'body' => 'Prévoir les tenues.']);
    $task = SessionTask::query()->create(['training_session_id' => $session->id, 'title' => 'Réserver la salle']);
    $note->delete();
    $task->delete();
    $room = plRoom('Salle bleue');
    $room->delete();
    app(SessionWriter::class)->trash($session);
    $this->travelTo(CarbonImmutable::parse(TrashRetention::SINCE, 'Europe/Paris')->addMonths(13));

    $this->artisan('tms:trash:purge')->assertSuccessful();

    expect(TrainingSession::withTrashed()->find($session->id))->not->toBeNull()
        ->and(SessionNote::withTrashed()->find($note->id))->toBeNull()
        ->and(SessionTask::withTrashed()->find($task->id))->toBeNull()
        ->and(Room::withTrashed()->find($room->id))->toBeNull()
        ->and(Seance::withTrashed()->find($seance->id))->toBeNull();
});

it('refuses a séance, a module, a note or a task of a cancelled session', function () {
    $session = plSession();
    $module = plModule($session);
    $seance = plSeance($module, '2026-09-02');
    app(Seances::class)->delete($seance);
    $extra = SessionModule::query()->create(['training_session_id' => $session->id, 'position' => 2, 'title' => 'Pratique', 'planned_minutes' => 60, 'dating_mode' => 'interval']);
    app(SessionModules::class)->delete($extra);
    $note = SessionNote::query()->create(['training_session_id' => $session->id, 'body' => 'Prévoir les tenues.']);
    $note->delete();
    $task = SessionTask::query()->create(['training_session_id' => $session->id, 'title' => 'Réserver la salle']);
    $task->delete();
    app(SessionWriter::class)->cancel($session, crmItem(ReferenceList::CancelReason, 'Report')->id);

    foreach (['sessions.seance' => $seance->id, 'sessions.module' => $extra->id, 'sessions.note' => $note->id, 'sessions.task' => $task->id] as $key => $id) {
        expect(stRefusal($key, $id))->toBe(SessionWriter::CANCELLED);
    }
});
