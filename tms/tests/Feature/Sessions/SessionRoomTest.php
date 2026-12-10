<?php

use App\Exceptions\UserFacingHttpException;
use App\Modules\Core\Companies\Company;
use App\Modules\Sessions\Planning\SeanceRows;
use App\Modules\Sessions\Resources\ClosurePeriods;
use App\Modules\Sessions\Resources\Rooms;
use App\Modules\Sessions\Sessions\SessionPlace;
use App\Modules\Sessions\Sessions\SessionWriter;
use App\Modules\Sessions\Sessions\TrainingSession;
use Illuminate\Validation\ValidationException;

require_once __DIR__.'/Support/lot2a.php';
require_once __DIR__.'/Support/planning.php';

beforeEach(function () {
    plSetUp();
});

function roomCompany(): Company
{
    return Company::query()->create(['name' => 'CAP FORMATION', 'vat_regime' => 'exempt',
        'address_line1' => '12 rue des Lilas', 'address_postal_code' => '74000', 'address_city' => 'Annecy']);
}

/**
 * @param  array<string, mixed>  $changes
 */
function roomUpdate(TrainingSession $session, array $changes): TrainingSession
{
    return app(SessionWriter::class)->update($session, [...$session->only(['training_id', 'organisation_id', 'modality_id', 'capacity', 'responsible_user_id', 'notes',
        'location_kind', 'location_company_id', 'location_text', 'room_id']),
        'kind' => 'inter', 'status' => 'planned', 'planned_hours' => '', 'starts_on' => '2026-12-07', 'ends_on' => '2026-12-09', ...$changes]);
}

it('holds a session in one of our rooms, the typed detail left aside', function () {
    $room = plRoom('Salle Mont-Blanc', 12);

    $session = l2Session(null, ['location_kind' => 'company', 'location_company_id' => roomCompany()->id, 'room_id' => $room->id, 'location_text' => 'ignoré']);

    expect($session->room_id)->toBe($room->id)
        ->and($session->location_text)->toBeNull()
        ->and(SessionPlace::of($session))->toBe('CAP FORMATION, 12 rue des Lilas, 74000 Annecy (Salle Mont-Blanc)');
});

it('prints the address of a room that has one', function () {
    $room = Rooms::save(null, ['name' => 'Salle Annexe', 'capacity' => null, 'address' => '3 avenue de Genève, 74000 Annecy', 'active' => true]);

    $session = l2Session(null, ['location_kind' => 'company', 'location_company_id' => roomCompany()->id, 'room_id' => $room->id]);

    expect(SessionPlace::of($session))->toBe('CAP FORMATION, Salle Annexe, 3 avenue de Genève, 74000 Annecy');
});

it('keeps a free place when no room is chosen', function () {
    $session = l2Session(null, ['location_kind' => 'company', 'location_company_id' => roomCompany()->id, 'room_id' => '', 'location_text' => 'Locaux de l\'entreprise Dupont']);

    expect($session->room_id)->toBeNull()
        ->and(SessionPlace::of($session))->toBe('CAP FORMATION, 12 rue des Lilas, 74000 Annecy (Locaux de l\'entreprise Dupont)');
});

it('forgets the room when the session leaves our premises', function () {
    $session = l2Session(null, ['location_kind' => 'company', 'location_company_id' => roomCompany()->id, 'room_id' => plRoom()->id]);

    $moved = roomUpdate($session, ['location_kind' => 'remote', 'location_text' => null]);

    expect($moved->room_id)->toBeNull();
});

it('refuses an unknown or deactivated room, but keeps the current one', function () {
    $company = roomCompany();
    $room = plRoom();
    $off = Rooms::save(null, ['name' => 'Ancienne salle', 'capacity' => null, 'address' => null, 'active' => false]);

    try {
        l2Session(null, ['location_kind' => 'company', 'location_company_id' => $company->id, 'room_id' => $off->id]);
        $this->fail('expected a validation error');
    } catch (ValidationException $e) {
        expect($e->errors()['room_id'][0])->toBe('Salle introuvable.');
    }

    $session = l2Session(null, ['location_kind' => 'company', 'location_company_id' => $company->id, 'room_id' => $room->id]);
    Rooms::save($room, ['name' => $room->name, 'capacity' => null, 'address' => null, 'active' => false]);

    expect(roomUpdate($session->fresh(), ['notes' => 'Changement'])->room_id)->toBe($room->id);
});

it('does not delete a room a session takes place in', function () {
    $room = plRoom();
    l2Session(null, ['location_kind' => 'company', 'location_company_id' => roomCompany()->id, 'room_id' => $room->id]);

    expect(fn () => Rooms::delete($room))->toThrow(UserFacingHttpException::class);
});

it('offers the active rooms on the session form and keeps the chosen one', function () {
    roomCompany();
    $room = plRoom('Salle Mont-Blanc', 12);
    plRoom('Salle Aravis');

    $this->actingAs(admin(twoFactor: true))->get('/sessions/create')->assertInertia(fn ($p) => $p
        ->where('options.rooms', fn ($o) => collect($o)->pluck('label')->all() === ['Salle Aravis', 'Salle Mont-Blanc (12 places)']));

    $session = l2Session(null, ['location_kind' => 'company', 'location_company_id' => Company::query()->first()->id, 'room_id' => $room->id]);

    $this->actingAs(admin(twoFactor: true))->get("/sessions/{$session->id}/edit")->assertInertia(fn ($p) => $p
        ->where('session.room_id', $room->id));
});

it('proposes the room of the session for its séances', function () {
    $room = plRoom();
    $session = l2Session(null, ['location_kind' => 'company', 'location_company_id' => roomCompany()->id, 'room_id' => $room->id]);

    expect(SeanceRows::options($session)['default_room'])->toBe($room->id)
        ->and(SeanceRows::options(l2Session())['default_room'])->toBeNull();
});

it('gives the closures of the organisme to the session form, for the estimated end', function () {
    $this->travelTo('2026-12-10 10:00:00');
    ClosurePeriods::save(null, ['starts_on' => '2026-12-24', 'ends_on' => '2027-01-02', 'label' => 'Vacances de Noël']);
    ClosurePeriods::save(null, ['starts_on' => '2020-08-01', 'ends_on' => '2020-08-31', 'label' => 'Été 2020']);

    $this->actingAs(admin(twoFactor: true))->get('/sessions/create')->assertInertia(fn ($p) => $p
        ->where('options.closures', [['starts_on' => '2026-12-24', 'ends_on' => '2027-01-02', 'label' => 'Vacances de Noël']]));
});
