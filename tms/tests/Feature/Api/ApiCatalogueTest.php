<?php

use App\Modules\Api\Switches\ApiSwitches;
use App\Modules\Catalogue\Training;
use App\Modules\Core\References\ReferenceItem;
use App\Modules\Core\References\ReferenceList;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/Support/api.php';

beforeEach(function () {
    apiSetUp();
    ApiSwitches::set('catalogue.read', true, $this->admin);
    $this->secret = apiKey(['catalogue.read']);
    $this->das = apiReference(ReferenceList::Das, 'Numérique');
});

function apiTraining(string $title, string $dasId, array $attributes = []): Training
{
    return Training::query()->create(['title' => $title, 'das_id' => $dasId, 'duration_hours' => '35.00', 'price_company' => '1200.50', 'price_individual' => '900.00', ...$attributes]);
}

it('lists active trainings only, paginated by 50', function () {
    foreach (range(1, 51) as $i) {
        apiTraining(sprintf('Formation %02d', $i), $this->das->id);
    }
    apiTraining('Ancienne', $this->das->id, ['is_active' => false]);

    $page1 = apiGet('formations', $this->secret)->assertOk();
    expect($page1->json('formations'))->toHaveCount(50)
        ->and($page1->json('total'))->toBe(51)
        ->and($page1->json('pages'))->toBe(2)
        ->and($page1->json('page'))->toBe(1)
        ->and($page1->json('formations.0.intitule'))->toBe('Formation 01');

    $page2 = apiGet('formations?page=2', $this->secret)->assertOk();
    expect($page2->json('formations'))->toHaveCount(1)
        ->and(collect($page2->json('formations'))->pluck('intitule'))->not->toContain('Ancienne');

    expect(DB::table('api_calls')->orderBy('created_at')->value('items'))->toBe(50);
});

it('exposes exactly the public fields', function () {
    apiTraining('Excel', $this->das->id, ['code' => 'XL1', 'rncp_code' => 'RNCP12345', 'audience' => 'Tout public', 'custom_values' => ['x' => 'secret']]);

    $first = apiGet('formations', $this->secret)->assertOk()->json('formations.0');

    expect(array_keys($first))->toBe(['id', 'code', 'intitule', 'das', 'duree_heures', 'duree_jours', 'public', 'prerequis', 'prix_entreprise_centimes', 'prix_particulier_centimes', 'code_rncp', 'code_rs', 'modifiee_le'])
        ->and($first['das'])->toBe(['id' => $this->das->id, 'libelle' => 'Numérique'])
        ->and($first['prix_entreprise_centimes'])->toBe(120050)
        ->and($first['prix_particulier_centimes'])->toBe(90000)
        ->and($first['duree_heures'])->toBe(35)
        ->and($first['code_rncp'])->toBe('RNCP12345');
});

it('filters by das', function () {
    $other = apiReference(ReferenceList::Das, 'Bâtiment');
    apiTraining('Excel', $this->das->id);
    apiTraining('Maçonnerie', $other->id);

    $response = apiGet('formations?das='.$other->id, $this->secret)->assertOk();
    expect(collect($response->json('formations'))->pluck('intitule')->all())->toBe(['Maçonnerie']);
});

it('shows the detail of an active training and 404 for an inactive one', function () {
    $training = apiTraining('Excel', $this->das->id, ['description' => 'Tableur', 'objectives' => ['Calculer', 'Trier']]);
    $inactive = apiTraining('Ancienne', $this->das->id, ['is_active' => false]);

    $detail = apiGet('formations/'.$training->id, $this->secret)->assertOk()->json();
    expect($detail['description'])->toBe('Tableur')
        ->and($detail['objectifs'])->toBe(['Calculer', 'Trier'])
        ->and($detail)->toHaveKeys(['methodes', 'evaluation', 'sanction', 'accessibilite', 'modalites_acces', 'resultats'])
        ->and($detail)->not->toHaveKey('custom_values');

    apiGet('formations/'.$inactive->id, $this->secret)->assertNotFound()->assertJsonPath('erreur.code', 'introuvable');
});
