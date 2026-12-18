<?php

use App\Modules\Core\Access\AccessScope;
use App\Modules\Core\Audit\AuditLog;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Marches\Region\RegionEnrolments;
use App\Modules\Marches\Region\RegionEntryForm;
use App\Modules\Marches\Region\RegionEntryForms;
use App\Modules\Sessions\Dossiers\Dossier;
use App\Modules\Sessions\Public\EntryFacts;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/Support/region.php';

beforeEach(fn () => rgSetUp());
afterEach(fn () => rgTearDown());

const RF_NIR = '1850578006084';

function rfUrl($e): string
{
    return "/marches/dossiers/{$e->dossier_id}/region-forms/{$e->id}";
}

it('opens the form with its proposals for a reader of the commitment', function () {
    [, , , [$e]] = rgFunded([rgTrainee('Martin', ['address_line1' => '12 rue de la Paix', 'postal_code' => '44000'])]);
    $this->actingAs(rgUser(['marches.view' => null]));

    $json = $this->getJson(rfUrl($e))->assertOk()->json();

    expect($json['form'])->toMatchArray(['street_number' => '12', 'street_label' => 'de la Paix', 'insee_code' => '44109', 'city' => 'NANTES', 'saved' => false])
        ->and($json['form'])->not->toHaveKey('boe_id')
        ->and($json['identity']['nir'])->toBeNull()
        ->and($json['identity']['nir_state'])->toBe('à renseigner')
        ->and($json['can'])->toBe(['update' => false, 'nir' => false, 'boe' => false])
        ->and($json['options']['region_street_type'])->not->toBeEmpty()
        ->and($json['communes'])->toBe([['insee_code' => '44109', 'name' => 'NANTES']])
        ->and(RegionEntryForm::query()->count())->toBe(1);

    $this->put(rfUrl($e), ['street_label' => 'X'])->assertForbidden();
});

it('answers 404 out of reach', function () {
    [, , , [$e]] = rgFunded([rgTrainee('Martin')]);

    $this->actingAs(rgUser(['marches.view' => AccessScope::Own]))->getJson(rfUrl($e))->assertNotFound();
    $this->actingAs(rgUser(['catalogue.view' => null]))->getJson(rfUrl($e))->assertNotFound();
    $this->actingAs(admin(twoFactor: true))->getJson("/marches/dossiers/{$e->dossier_id}/region-forms/".Str::uuid7())->assertNotFound();
});

it('lets the person who updates the dossier read and write the form', function () {
    [, , , [$e]] = rgFunded([rgTrainee('Martin')]);
    $this->actingAs(rgUser(['sessions.dossiers.view' => null, 'sessions.dossiers.update' => null]));

    $this->getJson(rfUrl($e))->assertOk()->assertJsonPath('can.update', true);
    $this->from('/dossiers/'.$e->dossier_id)->put(rfUrl($e), ['street_label' => 'des Lilas', 'france_travail_registered' => true])->assertRedirect('/dossiers/'.$e->dossier_id);

    expect(RegionEntryForm::query()->sole()->only(['street_label', 'france_travail_registered']))->toBe(['street_label' => 'des Lilas', 'france_travail_registered' => true]);
});

it('shows the NIR and the BOE with the sensitive right only, and proposes the NIR of the candidature', function () {
    $person = rgTrainee('Martin');
    [, , , [$e]] = rgFunded([$person]);
    EntryFacts::register(fn (array $ids) => [$e->dossier_id => ['person_id' => $person->id, 'france_travail_id' => null, 'rqth' => true, 'nir' => RF_NIR]]);
    $this->actingAs(admin(twoFactor: true));

    $json = $this->getJson(rfUrl($e))->assertOk()->json();
    expect($json['identity']['nir_proposed'])->toBe(RF_NIR)
        ->and($json['boe']['id'])->toBe(rgItem(ReferenceList::RegionBoe, '1')->id)
        ->and($json['can']['nir'])->toBeTrue()->and($json['can']['boe'])->toBeTrue();

    $this->put(rfUrl($e), ['nir' => RF_NIR.'91'])->assertSessionHasNoErrors();
    $json = $this->getJson(rfUrl($e))->json();
    expect($json['identity']['nir'])->toBe(RF_NIR)
        ->and($json['identity']['nir_masked'])->toBe('1 85 ** ** *** *** 91')
        ->and($json['identity']['nir_proposed'])->toBeNull();

    $reader = $this->actingAs(rgUser(['marches.view' => null]))->getJson(rfUrl($e))->json();
    expect($reader['identity']['nir'])->toBeNull()
        ->and($reader['identity']['nir_state'])->toBe('renseigné')
        ->and($reader['boe'])->toBe(['state' => 'renseigné'])
        ->and(json_encode($reader))->not->toContain(RF_NIR);
});

it('splits NIR and BOE on the Région form', function () {
    [, , , [$e]] = rgFunded([rgTrainee('Martin')]);
    $boe = rgItem(ReferenceList::RegionBoe, '1');
    $this->actingAs(rgUser(['marches.view' => null, 'marches.manage' => null, 'admissions.candidatures.view' => null, 'admissions.rqth.view' => null]));

    expect($this->getJson(rfUrl($e))->json('can'))->toBe(['update' => true, 'nir' => false, 'boe' => true]);
    $this->put(rfUrl($e), ['boe_id' => $boe->id, 'nir' => RF_NIR.'91'])->assertSessionHasNoErrors();

    expect(RegionEntryForm::query()->sole()->boe_id)->toBe($boe->id)
        ->and($this->actingAs(admin(twoFactor: true))->getJson(rfUrl($e))->json('identity.nir'))->toBeNull();
});

it('refuses a city outside the postal and INSEE codes, and lists the communes of a postal code', function () {
    [, , , [$e]] = rgFunded([rgTrainee('Martin')]);
    $this->actingAs(admin(twoFactor: true));

    $this->put(rfUrl($e), ['postal_code' => '44000', 'insee_code' => '44109', 'city' => 'RENNES'])->assertSessionHasErrors('city');
    $this->getJson('/marches/region/communes?postal_code=83400')->assertOk()->assertExactJson([['insee_code' => '83069', 'name' => 'GIENS'], ['insee_code' => '83069', 'name' => 'HYERES']]);
    $this->getJson('/marches/region/communes?postal_code=834')->assertOk()->assertExactJson([]);
    $this->postJson(rfUrl($e).'/address-proposal')->assertOk()->assertJsonStructure(['street_number', 'street_label']);
});

it('shows the state of each trainee on the dossier and on the commitment, never the NIR', function () {
    [$c, $l, $session, $e] = rgFunded([rgTrainee('Complète', ['nir' => RF_NIR]), rgTrainee('Incomplète')]);
    rgAction($l, $session);
    rgCompleteForm(RegionEntryForms::open(RegionEnrolments::find($e[0]->dossier_id, $e[0]->id)));
    $this->actingAs(admin(twoFactor: true));

    $dossier = $this->get('/dossiers/'.$e[0]->dossier_id)->assertOk();
    $block = collect($dossier->viewData('page')['props']['blocks'])->firstWhere('key', 'marches.region');
    expect($block['title'])->toBe('Fiche Région')
        ->and(collect($block['props']['enrolments'])->pluck('complete', 'name')->all())->toBe(['Léa Complète' => true, 'Léa Incomplète' => false])
        ->and(json_encode($dossier->viewData('page')))->not->toContain(RF_NIR);

    $page = $this->get("/marches/{$c->id}")->assertOk();
    $page->assertInertia(fn (Assert $p) => $p->has('lots.0.region', 2)->where('lots.0.region.1.complete', false));
    expect(json_encode($page->viewData('page')))->not->toContain(RF_NIR)
        ->and($page->viewData('page')['props']['lots'][0]['region'][1]['missing'])->toBeGreaterThan(0);
});

it('serves the commitment and the dossier with a number of queries independent of the trainees', function () {
    $count = function (string $url): int {
        test()->get($url)->assertOk();
        Cache::flush();
        DB::flushQueryLog();
        DB::enableQueryLog();
        test()->get($url)->assertOk();
        $n = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $n;
    };
    [$c, $l, $session, $e] = rgFunded([rgTrainee('Un'), rgTrainee('Deux')]);
    rgAction($l, $session);
    $this->actingAs(admin(twoFactor: true));
    $commitmentFew = $count("/marches/{$c->id}");
    $dossierFew = $count('/dossiers/'.$e[0]->dossier_id);

    $dossier = Dossier::query()->findOrFail($e[0]->dossier_id);
    foreach (['Trois', 'Quatre', 'Cinq', 'Six'] as $name) {
        l2Enrol($dossier, $session, rgTrainee($name));
    }

    expect($count("/marches/{$c->id}"))->toBe($commitmentFew)
        ->and($count('/dossiers/'.$e[0]->dossier_id))->toBeLessThanOrEqual($dossierFew + 1);
});

it('never flashes the NIR into the session when the form is refused', function () {
    [, , , [$e]] = rgFunded([rgTrainee('Martin')]);
    $this->actingAs(admin(twoFactor: true));

    $this->put(rfUrl($e), ['nir' => RF_NIR.'91', 'postal_code' => '44000', 'insee_code' => '44109', 'city' => 'RENNES'])->assertSessionHasErrors('city');

    expect(session()->getOldInput('nir'))->toBeNull()
        ->and(session()->getOldInput('city'))->toBe('RENNES');
});

it('masks the allowance answers in the audit log', function () {
    [, , , [$e]] = rgFunded([rgTrainee('Martin')]);
    $this->actingAs(admin(twoFactor: true));

    $this->put(rfUrl($e), ['aah_beneficiary' => true, 'rsa_beneficiary' => true])->assertSessionHasNoErrors();

    $log = AuditLog::query()->where('auditable_type', 'region_entry_form')->latest('id')->firstOrFail();
    expect($log->new_values['aah_beneficiary'] ?? null)->toBe('[donnée personnelle]')
        ->and($log->new_values['rsa_beneficiary'] ?? null)->toBe('[donnée personnelle]');
});
