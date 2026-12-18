<?php

use App\Modules\Core\Companies\Company;
use App\Modules\Core\Companies\CompanyEstablishment;
use App\Modules\Core\Companies\CompanyEstablishments;
use App\Modules\Core\Tenancy\Tenant;
use Inertia\Testing\AssertableInertia as Assert;

it('adds, changes and removes an establishment of a company', function () {
    inTenant();
    $this->actingAs(admin(twoFactor: true));
    $company = Company::factory()->default()->create();

    $this->post("/admin/companies/{$company->id}/establishments", [
        'label' => ' Mayenne ', 'siret' => '987 654 324 00019', 'address_city' => 'Mayenne',
    ])->assertSessionDoesntHaveErrors()->assertSessionHas('status', 'Établissement ajouté.');
    $e = CompanyEstablishment::query()->sole();
    expect($e->company_id)->toBe($company->id)->and($e->label)->toBe('Mayenne')->and($e->siret)->toBe('98765432400019');

    $this->get("/admin/companies/{$company->id}/edit")->assertInertia(fn (Assert $page) => $page
        ->where('establishments.0.id', $e->id)->where('establishments.0.siret', '98765432400019'));

    $this->put("/admin/companies/{$company->id}/establishments/{$e->id}", ['label' => 'Mayenne centre', 'siret' => '98765432400019'])
        ->assertSessionDoesntHaveErrors();
    expect($e->fresh()->label)->toBe('Mayenne centre');

    $this->delete("/admin/companies/{$company->id}/establishments/{$e->id}")->assertSessionHas('status', 'Établissement retiré.');
    $this->assertDatabaseMissing('company_establishments', ['id' => $e->id]);
});

it('refuses an invalid or duplicate SIRET', function () {
    inTenant();
    $this->actingAs(admin(twoFactor: true));
    $company = Company::factory()->default()->create();

    $this->post("/admin/companies/{$company->id}/establishments", ['label' => 'Mayenne', 'siret' => '98765432400010'])
        ->assertSessionHasErrors(['siret' => 'Indiquez un SIRET valide (14 chiffres).']);
    $this->post("/admin/companies/{$company->id}/establishments", ['label' => 'Mayenne', 'siret' => '98765432400019'])->assertSessionDoesntHaveErrors();
    $this->post("/admin/companies/{$company->id}/establishments", ['label' => 'Autre', 'siret' => '98765432400019'])
        ->assertSessionHasErrors(['siret' => 'Ce SIRET est déjà celui d\'un établissement.']);
    expect(CompanyEstablishment::query()->count())->toBe(1);
});

it('recognises the issuer of an invoice by its SIRET, the head office included', function () {
    inTenant();
    $company = Company::factory()->default()->create();
    CompanyEstablishment::query()->create(['company_id' => $company->id, 'label' => 'Mayenne', 'siret' => '98765432400019', 'address_city' => 'Mayenne']);

    expect(CompanyEstablishments::issuer($company->id, '98765432400019'))->toMatchArray(['label' => 'Mayenne', 'siret' => '98765432400019'])
        ->and(CompanyEstablishments::issuer($company->id, (string) $company->siret)['label'])->toBe('Siège')
        ->and(CompanyEstablishments::issuer($company->id, '12345678900015'))->toBeNull();
});

it('keeps the establishments of another organisme out of reach (RLS)', function () {
    inTenant();
    $company = Company::factory()->default()->create();
    $e = CompanyEstablishment::query()->create(['company_id' => $company->id, 'label' => 'Mayenne', 'siret' => '98765432400019']);

    $other = Tenant::factory()->create();
    inTenant($other);
    $this->actingAs(admin(twoFactor: true));
    $mine = Company::factory()->default()->create();

    expect(CompanyEstablishments::list($company->id))->toBe([]);
    $this->put("/admin/companies/{$mine->id}/establishments/{$e->id}", ['label' => 'X', 'siret' => '98765432400019'])->assertNotFound();
});

it('forbids the establishments to a user without companies.manage', function () {
    inTenant();
    $company = Company::factory()->default()->create();
    $this->actingAs(userWithPermissions([]));

    $this->post("/admin/companies/{$company->id}/establishments", ['label' => 'Mayenne', 'siret' => '98765432400019'])->assertForbidden();
});
