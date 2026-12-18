<?php

use App\Modules\Admissions\Candidatures\Candidature;
use App\Modules\Api\Switches\ApiSwitches;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Crm\Organisations\Organisation;
use App\Modules\Sessions\Sessions\TrainingSession;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/Support/api.php';
require_once __DIR__.'/../Sessions/Support/planning.php';
require_once __DIR__.'/../Sessions/Support/lot2a.php';
require_once __DIR__.'/../Admissions/Support/admissions.php';

beforeEach(function () {
    apiSetUp();
    plSetUp($this->tenant);
    adSetUp();
    $this->travelTo(CarbonImmutable::parse('2026-12-18 10:00', 'Europe/Paris'));
    ApiSwitches::set('figures.read', true, $this->admin);
    $this->secret = apiKey(['figures.read']);
});

function figuresEnrol(TrainingSession $session, int $count, ?Organisation $account = null): void
{
    $dossier = l2Dossier($account);
    foreach (range(1, $count) as $i) {
        l2Enrol($dossier, $session, makePerson('Stagiaire'.$i.$session->id));
    }
}

/** @return array<string, mixed> indicators keyed by « cle » */
function figures(string $query = ''): array
{
    return collect(apiGet('chiffres'.($query === '' ? '' : '?'.$query), test()->secret)->assertOk()->json('indicateurs'))->keyBy('cle')->all();
}

function figuresSet(): void
{
    $inter = l2Session(null, ['starts_on' => '2026-12-20', 'ends_on' => '2026-12-22', 'capacity' => 10]);
    figuresEnrol($inter, 6);
    $hotel = Organisation::query()->create(['name' => 'Hôtel du Lac']);
    $intra = l2Session(null, ['starts_on' => '2026-12-28', 'ends_on' => '2026-12-29', 'kind' => 'intra', 'capacity' => null, 'organisation_id' => $hotel->id]);
    figuresEnrol($intra, 2, $hotel);
    $cancelled = l2Session(null, ['starts_on' => '2026-12-21', 'ends_on' => '2026-12-21', 'capacity' => 8]);
    TrainingSession::query()->whereKey($cancelled->id)->update(['status' => 'cancelled', 'cancelled_on' => '2026-12-17',
        'cancel_reason_id' => apiReference(ReferenceList::CancelReason, 'Pas assez d\'inscrits')->id]);

    adCandidature(['positioning_received_on' => null, 'pathway' => null]);
    adCandidature(['person_id' => adPerson('Martin')->id, 'positioning_received_on' => null, 'pathway' => null]);
    $admitted = adCandidature(['person_id' => adPerson('Petit')->id]);
    Candidature::query()->whereKey($admitted->id)->update(['status' => 'admitted']);
}

it('computes the figures on a known set', function () {
    figuresSet();

    $response = apiGet('chiffres', $this->secret)->assertOk()->assertJsonPath('periode', ['du' => '2026-12-01', 'au' => '2026-12-31']);
    $f = collect($response->json('indicateurs'))->keyBy('cle')->all();

    expect($f['sessions.a_venir']['valeur'])->toBe(2)
        ->and($f['sessions.a_venir']['libelle'])->toBe('Sessions à venir')
        ->and($f['sessions.places_prevues']['valeur'])->toBe(10)
        ->and($f['sessions.inscrits']['valeur'])->toBe(8)
        ->and($f['sessions.taux_remplissage']['valeur'])->toEqual(60.0)
        ->and($f['sessions.taux_remplissage']['unite'])->toBe('pourcent')
        ->and($f['candidatures.recues']['valeur'])->toBe(3)
        ->and($f['candidatures.par_etape']['detail'])->toBe([['libelle' => 'Identifié', 'valeur' => 2], ['libelle' => 'Admis', 'valeur' => 1]]);
});

it('defaults to the current Paris month and refuses more than 366 days', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-31 23:30', 'Europe/Paris'));
    apiGet('chiffres', $this->secret)->assertOk()->assertJsonPath('periode', ['du' => '2026-12-01', 'au' => '2026-12-31']);

    apiGet('chiffres?du=2026-01-01&au=2027-01-02', $this->secret)->assertStatus(422)->assertJsonPath('erreur.code', 'donnees_invalides');
    apiGet('chiffres?du=2026-03-01&au=2026-02-01', $this->secret)->assertStatus(422);
    apiGet('chiffres?du=2026-01-01&au=2026-12-31', $this->secret)->assertOk();
});

it('filters by das', function () {
    figuresSet();
    $other = apiReference(ReferenceList::Das, 'Autre DAS');

    expect(figures('das='.$other->id)['sessions.a_venir']['valeur'])->toBe(0)
        ->and(figures('das='.$other->id)['candidatures.recues']['valeur'])->toBe(0)
        ->and(figures('das='.l2Training()->das_id)['sessions.a_venir']['valeur'])->toBe(2);
});

it('runs a constant number of queries', function () {
    $count = function (string $query): int {
        DB::enableQueryLog();
        DB::flushQueryLog();
        apiGet('chiffres?'.$query, $this->secret)->assertOk();
        $n = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $n;
    };
    apiGet('chiffres', $this->secret)->assertOk(); // stamps the key's last use
    figuresSet();
    $few = $count('du=2026-12-01&au=2026-12-30');
    foreach (range(1, 6) as $i) {
        figuresEnrol(l2Session(null, ['starts_on' => '2026-12-2'.$i, 'ends_on' => '2026-12-2'.$i, 'capacity' => 5]), 2);
        adCandidature(['person_id' => adPerson('Nom'.$i)->id]);
    }

    expect($count('du=2026-12-01&au=2026-12-29'))->toBe($few);
});

it('never exposes amounts nor names', function () {
    figuresSet();
    $body = apiGet('chiffres', $this->secret)->assertOk()->json();

    $strings = [];
    array_walk_recursive($body, function ($value, $key) use (&$strings) {
        expect((string) $key)->not->toEndWith('_centimes');
        if (is_string($value) && ! in_array($key, ['libelle', 'cle', 'unite', 'du', 'au'], true)) {
            $strings[] = "$key=$value";
        }
    });
    expect($strings)->toBe([])->and(json_encode($body))->not->toContain('Martin')->not->toContain('Hôtel');
});
