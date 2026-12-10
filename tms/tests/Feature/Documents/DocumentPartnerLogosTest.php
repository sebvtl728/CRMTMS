<?php

use App\Exceptions\UserFacingHttpException;
use App\Modules\Core\Companies\Company;
use App\Modules\Core\Companies\PartnerLogo;
use App\Modules\Core\Companies\PartnerLogos;
use App\Modules\Documents\Document;
use App\Modules\Documents\DocumentBatch;
use App\Modules\Documents\DocumentIssuer;
use App\Modules\Documents\Texts\DocumentType;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/Support/documents.php';

beforeEach(function () {
    fakeImportDisk();
    plSetUp();
    docGotenberg();
    $this->travelTo(CarbonImmutable::parse('2026-11-19 10:00', 'Europe/Paris'));
});

function docPartner(string $companyId, string $name, bool $default): PartnerLogo
{
    $image = imagecreatetruecolor(4, 4);
    ob_start();
    imagepng($image);
    $png = (string) ob_get_clean();

    return app(PartnerLogos::class)->store(Company::query()->findOrFail($companyId), $name, UploadedFile::fake()->createWithContent('logo.png', $png), $default);
}

it('prints the default partner logos on a contract issued without a choice', function () {
    $dossier = docIndividualDossier();
    docPartner($dossier->company_id, 'Région Pays de la Loire', true);
    docPartner($dossier->company_id, 'Fonds social européen', false);

    app(DocumentIssuer::class)->issue(admin(), DocumentType::Contract, $dossier->id);

    $html = docSentHtml();
    expect($html)->toContain('class="partners"', 'alt="Région Pays de la Loire"', 'src="data:image/png;base64,')
        ->not->toContain('Fonds social européen');
});

it('prints the chosen partner logos, or none', function () {
    $dossier = docCompanyDossier();
    docPartner($dossier->company_id, 'Région Pays de la Loire', true);
    $fse = docPartner($dossier->company_id, 'Fonds social européen', false);

    app(DocumentIssuer::class)->issue(admin(), DocumentType::Convention, $dossier->id, [$fse->id]);
    expect(docSentHtml())->toContain('alt="Fonds social européen"')->not->toContain('Région Pays de la Loire');

    $other = docCompanyDossier();
    app(DocumentIssuer::class)->issue(admin(), DocumentType::Convention, $other->id, []);
    expect(docSentHtml())->not->toContain('class="partners"');
});

it('refuses the partner logo of another company and issues nothing', function () {
    $dossier = docIndividualDossier();
    $foreign = docPartner(Company::factory()->create()->id, 'Ailleurs', true);

    expect(fn () => app(DocumentIssuer::class)->issue(admin(), DocumentType::Contract, $dossier->id, [$foreign->id]))
        ->toThrow(UserFacingHttpException::class, 'Ce logo partenaire n\'existe plus : rechargez la page.');
    expect(Document::query()->count())->toBe(0);
});

it('prints the partner logos on the individual contracts, never on the convocations', function () {
    $dossier = docCompanyDossier();
    $fse = docPartner($dossier->company_id, 'Fonds social européen', true);

    app(DocumentBatch::class)->issueForDossier(admin(), DocumentType::IndividualContract, $dossier->id, [$fse->id]);
    expect(docSentHtml())->toContain('alt="Fonds social européen"');

    expect(DocumentType::Convocation->showsPartnerLogos())->toBeFalse()
        ->and(DocumentType::InternalRules->showsPartnerLogos())->toBeFalse()
        ->and(DocumentType::ApprenticeshipConvention->showsPartnerLogos())->toBeTrue()
        ->and(DocumentType::IndividualContract->showsPartnerLogos())->toBeTrue();
});

it('offers the company\'s partner logos on the dossier and issues with the choice', function () {
    $dossier = docCompanyDossier();
    $region = docPartner($dossier->company_id, 'Région Pays de la Loire', true);
    $fse = docPartner($dossier->company_id, 'Fonds social européen', false);
    $this->actingAs(admin(twoFactor: true))->from("/dossiers/{$dossier->id}");

    $this->get("/dossiers/{$dossier->id}")->assertInertia(fn (Assert $p) => $p
        ->where('blocks', fn ($blocks) => ($block = collect($blocks)->firstWhere('key', 'documents.dossier')) !== null
            && $block['props']['partner_logos'] === [
                ['id' => $region->id, 'name' => 'Région Pays de la Loire', 'is_default' => true],
                ['id' => $fse->id, 'name' => 'Fonds social européen', 'is_default' => false],
            ]
            && $block['props']['issuable'][0]['partner_logos'] === true
            && collect($block['props']['issuable'])->firstWhere('value', 'internal_rules')['partner_logos'] === false));

    $this->post("/dossiers/{$dossier->id}/documents", ['type' => 'convention', 'partner_logos' => [$fse->id]])
        ->assertSessionHasNoErrors()->assertRedirect("/dossiers/{$dossier->id}");
    expect(docSentHtml())->toContain('alt="Fonds social européen"')->not->toContain('Région Pays de la Loire');

    $this->post("/dossiers/{$dossier->id}/documents", ['type' => 'internal_rules', 'partner_logos' => ['pas-un-uuid']])
        ->assertSessionHasErrors(['partner_logos.0' => 'Logo partenaire inconnu.']);
});
