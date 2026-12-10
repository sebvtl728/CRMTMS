<?php

use App\Exceptions\UserFacingHttpException;
use App\Modules\Core\Audit\AuditLog;
use App\Modules\Core\Companies\Company;
use App\Modules\Core\Companies\PartnerLogo;
use App\Modules\Core\Companies\PartnerLogos;
use App\Modules\Core\Tenancy\Tenant;
use App\Modules\Core\Tenancy\TenantContext;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(fn () => fakeImportDisk());

function partnerPng(): string
{
    $image = imagecreatetruecolor(4, 4);
    ob_start();
    imagepng($image);

    return (string) ob_get_clean();
}

function partnerUpload(string $name = 'region.png', ?string $content = null): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name, $content ?? partnerPng());
}

it('adds a named partner logo to a company, stored under the tenant directory', function () {
    $tenant = inTenant();
    $this->actingAs(admin(twoFactor: true));
    $company = Company::factory()->default()->create();
    $png = partnerPng();

    $this->post("/admin/companies/{$company->id}/partner-logos", ['name' => ' Région Pays de la Loire ', 'is_default' => true, 'logo' => partnerUpload('region.png', $png)])
        ->assertSessionDoesntHaveErrors()->assertSessionHas('status', 'Logo partenaire ajouté.');

    $logo = PartnerLogo::query()->sole();
    expect($logo->company_id)->toBe($company->id)
        ->and($logo->name)->toBe('Région Pays de la Loire')
        ->and($logo->is_default)->toBeTrue()
        ->and($logo->path)->toStartWith("tenants/{$tenant->id}/companies/{$company->id}/partners/")
        ->and($logo->path)->toEndWith('.png');
    Storage::disk('local')->assertExists($logo->path);
    expect(AuditLog::query()->where('event', 'company.partner_logo_added')->sole()->new_values)
        ->toMatchArray(['name' => 'Région Pays de la Loire', 'size' => strlen($png), 'sha256' => hash('sha256', $png)]);

    $this->get("/admin/companies/{$company->id}/edit")->assertInertia(fn (Assert $page) => $page
        ->where('company.partner_logos.0.id', $logo->id)
        ->where('company.partner_logos.0.name', 'Région Pays de la Loire')
        ->where('company.partner_logos.0.is_default', true)
        ->where('company.partner_logos.0.url', "/admin/companies/{$company->id}/partner-logos/{$logo->id}"));

    $this->get("/admin/companies/{$company->id}/partner-logos/{$logo->id}")->assertOk()
        ->assertHeader('Content-Type', 'image/png')->assertHeader('X-Content-Type-Options', 'nosniff');
    expect($this->get("/admin/companies/{$company->id}/partner-logos/{$logo->id}")->getContent())->toBe($png);
});

it('refuses a missing name, an svg, a renamed or an oversized image', function (array $input, string $field, string $message) {
    $this->actingAs(admin(twoFactor: true));
    $company = Company::factory()->default()->create();

    $this->post("/admin/companies/{$company->id}/partner-logos", [...['name' => 'FSE', 'logo' => partnerUpload()], ...$input])
        ->assertSessionHasErrors([$field => $message]);
    expect(PartnerLogo::query()->count())->toBe(0);
})->with([
    'no name' => [['name' => '  '], 'name', 'Donnez un nom au logo.'],
    'long name' => [['name' => str_repeat('a', 121)], 'name', 'Le nom ne peut pas dépasser 120 caractères.'],
    'no file' => [['logo' => null], 'logo', 'Choisissez une image.'],
    'svg' => [['logo' => UploadedFile::fake()->createWithContent('fse.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>')], 'logo', 'Le logo doit être une image PNG ou JPEG.'],
    'renamed' => [['logo' => UploadedFile::fake()->createWithContent('fse.png', 'not an image')], 'logo', 'Le logo doit être une image PNG ou JPEG.'],
    'too big' => [['logo' => UploadedFile::fake()->create('fse.png', 1025, 'image/png')], 'logo', 'Le logo ne doit pas dépasser 1 Mo.'],
]);

it('keeps at most twelve partner logos per company', function () {
    $this->actingAs(admin(twoFactor: true));
    $company = Company::factory()->default()->create();
    foreach (range(1, PartnerLogos::MAX_PER_COMPANY) as $i) {
        $this->post("/admin/companies/{$company->id}/partner-logos", ['name' => "Partenaire {$i}", 'logo' => partnerUpload()])->assertSessionDoesntHaveErrors();
    }

    $this->post("/admin/companies/{$company->id}/partner-logos", ['name' => 'De trop', 'logo' => partnerUpload()])
        ->assertSessionHasErrors(['logo' => 'Une société garde au plus 12 logos partenaires : retirez-en un avant d\'en ajouter un autre.']);
});

it('renames a partner logo, changes its default and removes it with its file', function () {
    $this->actingAs(admin(twoFactor: true));
    $company = Company::factory()->default()->create();
    $this->post("/admin/companies/{$company->id}/partner-logos", ['name' => 'FSE', 'logo' => partnerUpload()]);
    $logo = PartnerLogo::query()->sole();
    expect($logo->is_default)->toBeFalse();

    $this->patch("/admin/companies/{$company->id}/partner-logos/{$logo->id}", ['name' => 'Fonds social européen', 'is_default' => true])
        ->assertSessionDoesntHaveErrors();
    expect($logo->fresh()->name)->toBe('Fonds social européen')->and($logo->fresh()->is_default)->toBeTrue();

    $this->delete("/admin/companies/{$company->id}/partner-logos/{$logo->id}")->assertSessionHas('status', 'Logo partenaire retiré.');
    expect(PartnerLogo::query()->count())->toBe(0);
    Storage::disk('local')->assertMissing($logo->path);
    expect(AuditLog::query()->where('event', 'company.partner_logo_removed')->sole()->old_values)->toBe(['name' => 'Fonds social européen']);
});

it('answers 404 for the logo of another company and 403 without companies.manage', function () {
    $this->actingAs(admin(twoFactor: true));
    $company = Company::factory()->default()->create();
    $other = Company::factory()->create();
    $this->post("/admin/companies/{$other->id}/partner-logos", ['name' => 'FSE', 'logo' => partnerUpload()]);
    $logo = PartnerLogo::query()->sole();

    $this->get("/admin/companies/{$company->id}/partner-logos/{$logo->id}")->assertNotFound();
    $this->delete("/admin/companies/{$company->id}/partner-logos/{$logo->id}")->assertNotFound();
    expect(PartnerLogo::query()->count())->toBe(1);

    $this->actingAs(assistant());
    $this->get("/admin/companies/{$other->id}/partner-logos/{$logo->id}")->assertForbidden();
    $this->post("/admin/companies/{$other->id}/partner-logos", ['name' => 'X', 'logo' => partnerUpload()])->assertForbidden();
});

it('never shows the partner logos of another organisme', function () {
    inTenant();
    $company = Company::factory()->default()->create();
    app(PartnerLogos::class)->store($company, 'FSE', partnerUpload(), true);

    $elsewhere = app(TenantContext::class)->run(Tenant::factory()->create(), fn () => PartnerLogo::query()->count());
    expect($elsewhere)->toBe(0);
});

it('gives the logos of a document: the defaults, a choice, or none, and refuses another company\'s', function () {
    inTenant();
    $company = Company::factory()->default()->create();
    $other = Company::factory()->create();
    $logos = app(PartnerLogos::class);
    $region = $logos->store($company, 'Région', partnerUpload(), true);
    $fse = $logos->store($company, 'FSE', partnerUpload(), false);
    $foreign = $logos->store($other, 'Ailleurs', partnerUpload(), true);

    expect(array_column($logos->forDocument($company, null), 'name'))->toBe(['Région'])
        ->and(array_column($logos->forDocument($company, [$fse->id, $region->id]), 'name'))->toBe(['Région', 'FSE'])
        ->and($logos->forDocument($company, []))->toBe([])
        ->and($logos->forDocument($company, null)[0]['src'])->toStartWith('data:image/png;base64,');

    expect(fn () => $logos->forDocument($company, [$foreign->id]))->toThrow(UserFacingHttpException::class, 'Ce logo partenaire n\'existe plus : rechargez la page.');
});
