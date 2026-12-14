<?php

use App\Modules\Core\Audit\AuditLog;
use App\Modules\Core\References\CapFormationReferenceSeeder;
use App\Modules\Crm\CrmServiceProvider;
use App\Modules\Crm\Public\Trainees;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    CrmServiceProvider::registerReferenceUsage();
    CapFormationReferenceSeeder::run(tenant());
});

it('stores an encrypted NIR read back only by identities', function () {
    $person = makePerson('Martin', ['first_name' => 'Léa']);

    app(Trainees::class)->updateProfile($person->id, ['nir' => '1 85 05 78 006 084 91', 'nationality' => '250', 'birth_name' => 'Martin']);

    $identity = app(Trainees::class)->identities([$person->id])[$person->id];
    expect($identity['nir'])->toBe('1850578006084')
        ->and($identity['nationality'])->toBe('250')
        ->and($identity['birth_name'])->toBe('Martin')
        ->and(DB::table('people')->where('id', $person->id)->value('nir'))->not->toBe('1850578006084')
        ->and(json_encode(AuditLog::query()->get()->toArray()))->not->toContain('1850578006084');
});

it('refuses invalid administrative identities', function (array $changes, string $field, string $message) {
    $person = makePerson('Martin');

    try {
        app(Trainees::class)->updateProfile($person->id, $changes);
        $this->fail('ValidationException attendue');
    } catch (ValidationException $e) {
        expect($e->errors()[$field][0])->toBe($message);
    }
})->with([
    'clé fausse' => [['nir' => '185057800608492'], 'nir', 'N° de sécurité sociale invalide (13 caractères, ou 15 avec la clé).'],
    'pays inconnu' => [['nationality' => '999'], 'nationality', 'Pays inconnu.'],
    'naissance inconnue' => [['birth_country' => '999'], 'birth_country', 'Pays inconnu.'],
    'nom avec chiffre' => [['birth_name' => 'Martin2'], 'birth_name', 'Le nom de naissance ne doit pas contenir de chiffres.'],
    'insee' => [['birth_insee_code' => '4410'], 'birth_insee_code', 'Code INSEE invalide.'],
]);

it('accepts a Corsican INSEE code', function () {
    $person = makePerson('Martin');
    app(Trainees::class)->updateProfile($person->id, ['birth_insee_code' => '2A004', 'birth_place' => 'Ajaccio', 'birth_country' => '250']);

    expect(app(Trainees::class)->identities([$person->id])[$person->id])
        ->toMatchArray(['birth_insee_code' => '2A004', 'birth_place' => 'Ajaccio', 'birth_country' => '250']);
});

it('reads identities in one query', function () {
    $ids = collect(range(1, 5))->map(fn ($i) => makePerson("Nom{$i}")->id)->all();

    DB::enableQueryLog();
    app(Trainees::class)->identities(array_slice($ids, 0, 2));
    $two = count(DB::getQueryLog());
    DB::flushQueryLog();
    $rows = app(Trainees::class)->identities($ids);

    expect(count(DB::getQueryLog()))->toBe($two)->toBe(1)
        ->and($rows)->toHaveCount(5)
        ->and(app(Trainees::class)->identities([]))->toBe([]);
});

it('shows the administrative identity without the NIR', function () {
    $person = makePerson('Martin');
    app(Trainees::class)->updateProfile($person->id, ['nir' => '1850578006084', 'nationality' => '250', 'birth_place' => 'Nantes']);
    $empty = makePerson('Vide');

    $response = $this->actingAs(admin(twoFactor: true))->get("/crm/people/{$person->id}")->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->where('administrative.nir', 'renseigné')
        ->where('administrative.nationality', 'France')
        ->where('administrative.birth_place', 'Nantes')
        ->missing('administrative.birth_name'));
    expect(json_encode($response->viewData('page')['props']))->not->toContain('1850578006084');

    $this->get("/crm/people/{$empty->id}")->assertInertia(fn (Assert $page) => $page->where('administrative', []));
});
