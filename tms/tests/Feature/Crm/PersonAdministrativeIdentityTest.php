<?php

use App\Modules\Core\References\CapFormationReferenceSeeder;
use App\Modules\Crm\CrmServiceProvider;
use App\Modules\Crm\People\Person;
use App\Modules\Crm\Public\Trainees;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    CrmServiceProvider::registerReferenceUsage();
    CapFormationReferenceSeeder::run(tenant());
});

it('edits the administrative identity on the person form, the NIR typed only, never shown back', function () {
    $person = makePerson('Durand', ['nir' => '1850578006084']);
    $this->actingAs(admin(twoFactor: true));

    $this->get("/crm/people/{$person->id}/edit")->assertOk()->assertInertia(fn (Assert $p) => $p
        ->where('person.nir_state', 'renseigné')
        ->missing('person.nir')
        ->where('identity.can_nir', true)
        ->has('identity.countries'));

    $this->put("/crm/people/{$person->id}", ['last_name' => 'Durand', 'birth_name' => ' Petit ', 'nationality' => '250', 'birth_country' => '250',
        'birth_place' => 'Nantes', 'birth_insee_code' => '2a004', 'nir' => ''])->assertRedirect()->assertSessionHasNoErrors();
    expect(app(Trainees::class)->identities([$person->id])[$person->id])->toMatchArray([
        'birth_name' => 'Petit', 'nationality' => '250', 'birth_place' => 'Nantes', 'birth_insee_code' => '2A004', 'nir' => '1850578006084',
    ]);

    $this->put("/crm/people/{$person->id}", ['last_name' => 'Durand', 'nir' => '2 85 05 78 006 084'])->assertRedirect()->assertSessionHasNoErrors();
    expect(app(Trainees::class)->identities([$person->id])[$person->id]['nir'])->toBe('2850578006084');

    $this->put("/crm/people/{$person->id}", ['last_name' => 'Durand', 'nir' => '123', 'birth_country' => '999', 'birth_name' => 'P3tit'])
        ->assertSessionHasErrors(['nir', 'birth_country', 'birth_name']);
});

it('ignores the NIR typed by a user without the right to the sensitive data', function () {
    $user = userWithPermissions(['crm.fiches.view', 'crm.fiches.update']);
    $person = makePerson('Durand');
    $this->actingAs($user);

    $this->get("/crm/people/{$person->id}/edit")->assertInertia(fn (Assert $p) => $p->where('identity.can_nir', false));
    $this->put("/crm/people/{$person->id}", ['last_name' => 'Durand', 'birth_place' => 'Lyon', 'nir' => '1850578006084'])->assertRedirect();

    $fresh = Person::query()->findOrFail($person->id);
    expect($fresh->birth_place)->toBe('Lyon')
        ->and(app(Trainees::class)->identities([$person->id])[$person->id]['nir'])->toBeNull();
});
