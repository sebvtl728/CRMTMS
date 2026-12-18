<?php

use App\Modules\Admissions\ApiReceptions\ApiReception;
use App\Modules\Admissions\Candidatures\Candidature;
use App\Modules\Admissions\Gdpr\PurgeApiReceptions;
use App\Modules\Admissions\Permissions;
use App\Modules\Api\Switches\ApiSwitches;
use App\Modules\Core\Access\AccessScope;
use App\Modules\Core\References\ReferenceItem;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Crm\Organisations\Organisation;
use App\Modules\Crm\People\Person;
use App\Modules\Crm\Public\FicheLinks;
use App\Modules\Sessions\Sessions\TrainingSession;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/Support/api.php';
require_once __DIR__.'/../Sessions/Support/planning.php';
require_once __DIR__.'/../Sessions/Support/lot2a.php';

beforeEach(function () {
    apiSetUp();
    plSetUp($this->tenant);
    ApiSwitches::set('candidatures.receive', true, $this->admin);
    ApiSwitches::set('trainee_lists.receive', true, $this->admin);
    $this->reviewer = admin(twoFactor: true);
    $this->training = l2Training();
    $this->secret = apiKey(['candidatures.receive', 'trainee_lists.receive']);
});

/** @param array<string, mixed> $overrides */
function apiReceived(string $secret, array $overrides = []): ApiReception
{
    $id = apiPost('candidatures', $secret, [
        'prenom' => 'Léa', 'nom' => 'Martin', 'email' => 'lea.martin@example.org', 'telephone' => '0612345678',
        'consentement' => true, 'formation_id' => test()->training->id, ...$overrides,
    ])->assertSuccessful()->json('id');

    return ApiReception::query()->findOrFail($id);
}

function reviewUrl(ApiReception $r, string $action = ''): string
{
    return '/admissions/recues-api/'.$r->id.($action === '' ? '' : '/'.$action);
}

it('validates a reception into a new person and a new candidature', function () {
    $origin = apiReference(ReferenceList::ContactOrigin, 'Site internet');
    ApiSwitches::setOrigin($origin->id, $this->admin);
    $session = l2Session($this->training, ['starts_on' => '2027-02-01', 'ends_on' => '2027-02-05']);
    $reception = apiReceived($this->secret, ['session_id' => $session->id]);

    $this->actingAs($this->reviewer)->post(reviewUrl($reception, 'validate'), ['person_id' => null])->assertRedirect();

    $person = Person::query()->where('last_name', 'Martin')->sole();
    $candidature = Candidature::query()->sole();
    expect($candidature->person_id)->toBe($person->id)
        ->and($candidature->status->value)->toBe('identified')
        ->and($candidature->training_id)->toBe($this->training->id)
        ->and($candidature->target_session_id)->toBe($session->id)
        ->and($candidature->origin_id)->toBe($origin->id)
        ->and($candidature->prescriber_organisation_id)->toBeNull();
    $reception->refresh();
    expect($reception->status)->toBe('validated')
        ->and($reception->data)->toBeNull()
        ->and($reception->person_id)->toBe($person->id)
        ->and($reception->candidature_id)->toBe($candidature->id);
});

it('sets the key prescriber and the list reference on the candidature', function () {
    $carsat = Organisation::query()->create(['name' => 'CARSAT Rhône-Alpes']);
    $secret = apiKey(['trainee_lists.receive'], 'CARSAT', $carsat->id);
    apiPost('listes-stagiaires', $secret, ['reference' => 'CARSAT-BC12', 'formation_id' => $this->training->id,
        'stagiaires' => [['prenom' => 'Jérôme', 'nom' => 'Durand', 'email' => 'jerome@example.org']]])->assertCreated();
    $reception = ApiReception::query()->sole();

    $this->actingAs($this->reviewer)->post(reviewUrl($reception, 'validate'))->assertRedirect();

    $candidature = Candidature::query()->sole();
    expect($candidature->prescriber_organisation_id)->toBe($carsat->id)
        ->and($candidature->prescription_number)->toBe('CARSAT-BC12');
});

it('completes a similar person instead of creating one', function () {
    $lea = makePerson('Martin', ['first_name' => 'Léa', 'email' => 'lea.martin@example.org']);
    $reception = apiReceived($this->secret, ['ville' => 'Lyon']);

    $preview = $this->actingAs($this->reviewer)->getJson(reviewUrl($reception, 'preview').'?person_id='.$lea->id)->assertOk();
    expect(collect($preview->json('similar'))->pluck('id'))->toContain($lea->id);

    $this->post(reviewUrl($reception, 'validate'), ['person_id' => $lea->id])->assertRedirect();

    expect(Person::query()->where('last_name', 'Martin')->count())->toBe(1)
        ->and($lea->refresh()->city)->toBe('Lyon')
        ->and(Candidature::query()->sole()->person_id)->toBe($lea->id);
});

it('skips a cancelled session and an inactive training with a note', function () {
    $session = l2Session($this->training, ['starts_on' => '2027-02-01', 'ends_on' => '2027-02-05']);
    $reception = apiReceived($this->secret, ['session_id' => $session->id]);
    TrainingSession::query()->whereKey($session->id)->update(['status' => 'cancelled', 'cancelled_on' => '2026-12-17',
        'cancel_reason_id' => apiReference(ReferenceList::CancelReason, 'Pas assez d\'inscrits')->id]);

    $this->actingAs($this->reviewer)->post(reviewUrl($reception, 'validate'))->assertSessionHas('status', fn (string $s) => str_contains($s, 'Session annulée'));
    expect(Candidature::query()->sole()->target_session_id)->toBeNull();

    $other = apiReceived($this->secret, ['email' => 'autre@example.org', 'nom' => 'Autre']);
    $this->training->update(['is_active' => false]);
    $this->post(reviewUrl($other, 'validate'))->assertSessionHas('status', fn (string $s) => str_contains($s, 'Formation retirée'));
    expect(Candidature::query()->count())->toBe(1)->and($other->refresh()->status)->toBe('validated');
});

it('refuses to validate twice', function () {
    $reception = apiReceived($this->secret);
    $this->actingAs($this->reviewer)->post(reviewUrl($reception, 'validate'))->assertRedirect();
    $this->post(reviewUrl($reception, 'validate'))->assertStatus(409);
    expect(Candidature::query()->count())->toBe(1);
});

it('discards and erases the data', function () {
    $reception = apiReceived($this->secret);
    $this->actingAs($this->reviewer)->post(reviewUrl($reception, 'discard'), ['reason' => 'Doublon du formulaire'])->assertRedirect();

    $reception->refresh();
    expect($reception->status)->toBe('discarded')->and($reception->data)->toBeNull()->and($reception->discard_reason)->toBe('Doublon du formulaire');
    expect(Person::query()->where('last_name', 'Martin')->exists())->toBeFalse();
});

it('lists the pending receptions and validates all without similar people', function () {
    apiReceived($this->secret);
    apiReceived($this->secret, ['nom' => 'Durand', 'email' => 'durand@example.org', 'reference' => 'x2']);
    makePerson('Durand', ['first_name' => 'Léa', 'email' => 'durand@example.org']);

    $this->actingAs($this->reviewer)->get('/admissions/recues-api')->assertOk()
        ->assertInertia(fn ($page) => $page->component('admissions/api-receptions/index')->has('receptions', 2));
    $this->post('/admissions/recues-api/validate-all')->assertRedirect();

    expect(ApiReception::query()->where('status', 'pending')->count())->toBe(1);
});

it('hides receptions of another DAS', function () {
    $reception = apiReceived($this->secret);
    $other = apiReference(ReferenceList::Das, 'Autre DAS');
    $user = l2User([Permissions::CANDIDATURES_VIEW => AccessScope::Das, Permissions::CANDIDATURES_UPDATE => AccessScope::Das, Permissions::API_RECEPTIONS_REVIEW => AccessScope::Das]);
    followDas($user, $other);

    $this->actingAs($user)->get(reviewUrl($reception))->assertNotFound();
    $this->post(reviewUrl($reception, 'validate'))->assertNotFound();
    $this->get('/admissions/recues-api')->assertOk()->assertInertia(fn ($page) => $page->has('receptions', 0));

    followDas($user, ReferenceItem::query()->findOrFail($this->training->das_id));
    $this->get('/admissions/recues-api')->assertOk()->assertInertia(fn ($page) => $page->has('receptions', 1));
});

it('purges pending receptions after 6 months', function () {
    $old = apiReceived($this->secret);
    $recent = apiReceived($this->secret, ['reference' => 'r2', 'email' => 'r2@example.org']);
    DB::table('api_receptions')->where('id', $old->id)->update(['received_at' => CarbonImmutable::now()->subMonths(7)]);

    expect(app(PurgeApiReceptions::class)->run())->toBe(1);
    $old->refresh();
    expect($old->status)->toBe('discarded')->and($old->data)->toBeNull()->and($old->discard_reason)->toBe('Non traitée en 6 mois')
        ->and($recent->refresh()->status)->toBe('pending');
});

it('anonymises and exports the receptions of a person', function () {
    $reception = apiReceived($this->secret);
    $this->actingAs($this->reviewer)->post(reviewUrl($reception, 'validate'))->assertRedirect();
    $personId = $reception->refresh()->person_id;

    $export = FicheLinks::export($personId);
    expect(json_encode($export))->toContain('Site web');

    FicheLinks::anonymise([$personId]);
    expect($reception->refresh()->person_id)->toBeNull();
});

it('keeps the candidate message as a done note on the CRM person', function () {
    $reception = apiReceived($this->secret, ['message' => "Demandeur d'emploi, disponible en mars."]);

    $this->actingAs($this->reviewer)->post(reviewUrl($reception, 'validate'), ['person_id' => null])->assertRedirect();

    $person = Person::query()->where('last_name', 'Martin')->sole();
    $note = DB::table('activities')->where('person_id', $person->id)->sole();
    expect($note->report)->toBe("Demandeur d'emploi, disponible en mars.")
        ->and($note->subject)->toBe("Message reçu par l'API (Site web)")
        ->and($note->done_at)->not->toBeNull()
        ->and($note->responsible_user_id)->toBe($this->reviewer->id);
});

it('asks before discarding in the queue page', function () {
    expect(file_get_contents(resource_path('js/pages/admissions/api-receptions/index.tsx')))->toContain("window.confirm('Écarter cette réception");
});
