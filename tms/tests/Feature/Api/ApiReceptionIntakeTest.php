<?php

use App\Modules\Admissions\Candidatures\Candidature;
use App\Modules\Api\Switches\ApiSwitches;
use App\Modules\Catalogue\Training;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Crm\People\Person;
use App\Modules\Sessions\Sessions\TrainingSession;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

require_once __DIR__.'/Support/api.php';
require_once __DIR__.'/../Sessions/Support/planning.php';
require_once __DIR__.'/../Sessions/Support/lot2a.php';

beforeEach(function () {
    apiSetUp();
    plSetUp($this->tenant);
    ApiSwitches::set('candidatures.receive', true, $this->admin);
    ApiSwitches::set('trainee_lists.receive', true, $this->admin);
    $this->secret = apiKey(['candidatures.receive', 'trainee_lists.receive']);
    $this->training = l2Training();
});

/** @param array<string, mixed> $overrides */
function apiCandidature(array $overrides = []): array
{
    return [
        'reference' => 'site-2026-00042', 'civilite' => 'Mme', 'prenom' => 'Léa', 'nom' => 'Martin',
        'email' => 'lea@example.org', 'telephone' => '06 12 34 56 78', 'date_naissance' => '1998-04-02',
        'code_postal' => '69003', 'ville' => 'Lyon', 'message' => 'Je souhaite me former.', 'consentement' => true,
        ...$overrides,
    ];
}

/** @return list<array<string, string>> */
function apiTrainees(int $count = 3): array
{
    return array_map(fn (int $i) => ['prenom' => 'Prénom'.$i, 'nom' => 'Nom'.$i, 'email' => "stagiaire$i@example.org", 'reference' => "L$i"], range(1, $count));
}

function apiPostCsv(string $secret, string $body, string $query): TestResponse
{
    return test()->call('POST', API_HOST.'/api/v1/listes-stagiaires?'.$query, [], [], [], [
        'HTTP_AUTHORIZATION' => "Bearer $secret", 'CONTENT_TYPE' => 'text/csv; charset=utf-8', 'HTTP_ACCEPT' => 'application/json',
    ], $body);
}

it('receives a candidature encrypted and pending', function () {
    $response = apiPost('candidatures', $this->secret, apiCandidature(['formation_id' => $this->training->id]))->assertCreated()
        ->assertJsonPath('statut', 'a_verifier');

    $row = DB::table('api_receptions')->first();
    expect($row->id)->toBe($response->json('id'))
        ->and($row->status)->toBe('pending')
        ->and($row->kind)->toBe('candidature')
        ->and($row->training_id)->toBe($this->training->id)
        ->and($row->consent_at)->not->toBeNull()
        ->and($row->data)->not->toContain('Martin')
        ->and(Person::query()->where('last_name', 'Martin')->exists())->toBeFalse()
        ->and(Candidature::query()->count())->toBe(0);
});

it('requires consent, names and a contact', function () {
    apiPost('candidatures', $this->secret, apiCandidature(['consentement' => null]))->assertStatus(422)
        ->assertJsonPath('erreur.code', 'donnees_invalides')
        ->assertJsonStructure(['erreur' => ['champs' => ['consentement']]]);
    apiPost('candidatures', $this->secret, apiCandidature(['email' => null, 'telephone' => null]))->assertStatus(422)
        ->assertJsonStructure(['erreur' => ['champs' => ['email']]]);
    apiPost('candidatures', $this->secret, apiCandidature(['nom' => '']))->assertStatus(422)
        ->assertJsonStructure(['erreur' => ['champs' => ['nom']]]);

    expect(DB::table('api_receptions')->count())->toBe(0);
});

it('is idempotent by reference', function () {
    $first = apiPost('candidatures', $this->secret, apiCandidature())->assertCreated()->json('id');
    $again = apiPost('candidatures', $this->secret, apiCandidature())->assertOk()->json('id');
    expect($again)->toBe($first)->and(DB::table('api_receptions')->count())->toBe(1);

    $other = apiKey(['candidatures.receive'], 'Autre site');
    apiPost('candidatures', $other, apiCandidature())->assertCreated();
    expect(DB::table('api_receptions')->count())->toBe(2);
});

it('checks the training and the session', function () {
    $inactive = Training::query()->create(['title' => 'Ancienne', 'das_id' => $this->training->das_id, 'duration_hours' => '7.00', 'is_active' => false]);
    apiPost('candidatures', $this->secret, apiCandidature(['formation_id' => $inactive->id]))->assertStatus(422)
        ->assertJsonStructure(['erreur' => ['champs' => ['formation']]]);

    $other = l2Training('SST', 'Hôtellerie-restauration');
    $session = l2Session($other, ['starts_on' => '2027-01-11', 'ends_on' => '2027-01-12']);
    apiPost('candidatures', $this->secret, apiCandidature(['formation_id' => $this->training->id, 'session_id' => $session->id]))->assertStatus(422)
        ->assertJsonStructure(['erreur' => ['champs' => ['session']]]);

    $cancelled = l2Session($this->training, ['starts_on' => '2027-01-11', 'ends_on' => '2027-01-12']);
    TrainingSession::query()->whereKey($cancelled->id)->update(['status' => 'cancelled', 'cancelled_on' => '2026-12-17',
        'cancel_reason_id' => apiReference(ReferenceList::CancelReason, 'Pas assez d\'inscrits')->id]);
    apiPost('candidatures', $this->secret, apiCandidature(['formation_id' => $this->training->id, 'session_id' => $cancelled->id]))->assertStatus(422)
        ->assertJsonStructure(['erreur' => ['champs' => ['session']]]);

    $ok = l2Session($this->training, ['starts_on' => '2027-02-01', 'ends_on' => '2027-02-02']);
    apiPost('candidatures', $this->secret, apiCandidature(['formation_code' => null, 'formation_id' => $this->training->id, 'session_id' => $ok->id]))->assertCreated();
    expect(DB::table('api_receptions')->value('training_session_id'))->toBe($ok->id);
});

it('receives a JSON list all or nothing', function () {
    $rows = apiTrainees();
    $rows[1]['nom'] = '';
    apiPost('listes-stagiaires', $this->secret, ['reference' => 'CARSAT-BC12', 'formation_id' => $this->training->id, 'stagiaires' => $rows])
        ->assertStatus(422)->assertJsonStructure(['erreur' => ['champs' => ['stagiaires.1.nom']]]);
    expect(DB::table('api_receptions')->count())->toBe(0);

    $response = apiPost('listes-stagiaires', $this->secret, ['reference' => 'CARSAT-BC12', 'formation_id' => $this->training->id, 'stagiaires' => apiTrainees()])
        ->assertCreated()->assertJsonPath('recus', 3)->assertJsonPath('deja_recus', 0);

    $rows = DB::table('api_receptions')->get();
    expect($rows)->toHaveCount(3)
        ->and($rows->pluck('batch_id')->unique()->all())->toBe([$response->json('lot')])
        ->and($rows->pluck('kind')->unique()->all())->toBe(['trainee_list'])
        ->and($rows->pluck('batch_ref')->unique()->all())->toBe(['CARSAT-BC12']);
});

it('receives a CSV list with BOM, CRLF and accented headers', function () {
    $csv = "\u{FEFF}Civilité;Prénom;Nom;E-mail;Téléphone;Référence\r\nMme;Léa;Martin;lea@example.org;0612345678;A1\r\n\r\nM.;Jérôme;Durand;;06 98 76 54 32;A2\r\n";

    apiPostCsv($this->secret, $csv, 'formation_id='.$this->training->id.'&reference=MOAIJ-1')
        ->assertCreated()->assertJsonPath('recus', 2);
    expect(DB::table('api_receptions')->count())->toBe(2);

    $bad = "prenom;nom;email\r\nLéa;Martin;lea@example.org\r\nJérôme;;jerome@example.org\r\n";
    apiPostCsv($this->secret, $bad, 'formation_id='.$this->training->id.'&reference=MOAIJ-2')
        ->assertStatus(422)->assertJsonStructure(['erreur' => ['champs' => ['ligne 3.nom']]]);
});

it('refuses more than 200 trainees', function () {
    apiPost('listes-stagiaires', $this->secret, ['formation_id' => $this->training->id, 'stagiaires' => apiTrainees(201)])
        ->assertStatus(422)->assertJsonPath('erreur.code', 'trop_de_lignes');
    expect(DB::table('api_receptions')->count())->toBe(0);
});

it('replays a list by reference without doubling', function () {
    $body = ['reference' => 'CARSAT-BC12', 'formation_id' => $this->training->id, 'stagiaires' => apiTrainees()];
    $lot = apiPost('listes-stagiaires', $this->secret, $body)->assertCreated()->json('lot');

    apiPost('listes-stagiaires', $this->secret, $body)->assertOk()
        ->assertJsonPath('lot', $lot)->assertJsonPath('recus', 0)->assertJsonPath('deja_recus', 3);
    apiPost('listes-stagiaires', $this->secret, [...$body, 'stagiaires' => apiTrainees(2)])->assertStatus(409)
        ->assertJsonPath('erreur.code', 'reference_deja_recue');

    expect(DB::table('api_receptions')->count())->toBe(3);
});

it('needs a training for a list', function () {
    apiPost('listes-stagiaires', $this->secret, ['stagiaires' => apiTrainees()])->assertStatus(422)
        ->assertJsonStructure(['erreur' => ['champs' => ['formation']]]);
});

it('refuses a session whose training is inactive when only the session is given', function () {
    $inactive = Training::query()->create(['title' => 'Ancienne', 'das_id' => $this->training->das_id, 'duration_hours' => '7.00', 'is_active' => true]);
    $session = l2Session($inactive, ['starts_on' => '2027-03-01', 'ends_on' => '2027-03-02']);
    Training::query()->whereKey($inactive->id)->update(['is_active' => false]);

    apiPost('candidatures', $this->secret, apiCandidature(['formation_id' => null, 'formation_code' => null, 'session_id' => $session->id]))->assertStatus(422)
        ->assertJsonStructure(['erreur' => ['champs' => ['formation']]]);
    expect(DB::table('api_receptions')->count())->toBe(0);
});
