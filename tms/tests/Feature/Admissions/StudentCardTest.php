<?php

use App\Modules\Admissions\Alternance\AlternanceContract;
use App\Modules\Admissions\Candidatures\CandidatureFile;
use App\Modules\Core\Companies\Company;
use App\Modules\Core\Companies\CompanyBranding;
use App\Modules\Core\Companies\PartnerLogos;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;

require_once __DIR__.'/Support/admissions.php';
require_once __DIR__.'/Support/booklet.php';

beforeEach(function () {
    adSetUp();
    Storage::fake('local');
    $this->company = Company::factory()->default()->create([
        'name' => 'CAP FORMATION', 'address_line1' => '1 rue du Port', 'address_postal_code' => '44000', 'address_city' => 'Nantes',
        'phone' => '02 40 11 22 33', 'training_director' => 'Camille Roy',
    ]);
    config(['documents.gotenberg_url' => 'http://gotenberg:3000']);
    $this->html = null;
    Http::fake(['gotenberg:3000/*' => function (HttpRequest $request) {
        foreach ($request->data() as $part) {
            if (($part['filename'] ?? null) === 'index.html') {
                $this->html = $part['contents'];
            }
        }

        return Http::response('%PDF-1.7 carte', 200, ['Content-Type' => 'application/pdf']);
    }]);
});

/** A PNG data URI with a drawn line. */
function cardDrawing(): string
{
    $image = imagecreatetruecolor(300, 100);
    imagefill($image, 0, 0, (int) imagecolorallocate($image, 255, 255, 255));
    imagefilledrectangle($image, 20, 40, 260, 50, (int) imagecolorallocate($image, 20, 32, 60));
    ob_start();
    imagepng($image);

    return 'data:image/png;base64,'.base64_encode((string) ob_get_clean());
}

it('prints the mentions of article D6222-44 on both faces, with the photo and the two signatures', function () {
    $c = bookletApprentice();
    app(CompanyBranding::class)->storeSignature($this->company, UploadedFile::fake()->image('cachet.png', 200, 80));
    app(PartnerLogos::class)->store($this->company, 'Ministère du Travail', UploadedFile::fake()->image('ministere.png', 120, 60), false);
    app(PartnerLogos::class)->store($this->company, 'Région', UploadedFile::fake()->image('region.png', 60, 60), true);
    $this->actingAs(admin(twoFactor: true));
    $this->post("/admissions/candidatures/{$c->id}/files", ['kind' => 'card_photo', 'file' => UploadedFile::fake()->image('lea.jpg', 300, 400)])->assertSessionHasNoErrors();
    $this->post("/admissions/candidatures/{$c->id}/carte-etudiant/signature", ['drawing' => cardDrawing()])->assertSessionHasNoErrors();

    $this->get("/admissions/candidatures/{$c->id}")->assertInertia(fn (AssertableInertia $p) => $p->where('candidature.student_card.missing', []));
    $response = $this->get("/admissions/candidatures/{$c->id}/carte-etudiant.pdf")->assertOk();

    expect($response->headers->get('Content-Disposition'))->toContain('carte-etudiant-metiers-')
        ->and($response->headers->get('Cache-Control'))->toContain('no-store');
    $html = html_entity_decode((string) $this->html, ENT_QUOTES);
    $expected = [
        "Carte d'étudiant des métiers", 'Cette carte est strictement personnelle', 'DURAND', 'Léa', '12/05/2004', '04/01/2027', '31/03/2027',
        'CAP FORMATION', '1 rue du Port', '44000 Nantes', '02 40 11 22 33', 'Camille Roy', "Merci de retourner cette carte à l'adresse indiquée ci-dessus",
    ];
    expect(array_values(array_filter($expected, fn (string $t) => ! str_contains($html, $t))))->toBe([])
        ->and(substr_count($html, "Carte d'étudiant des métiers"))->toBeGreaterThanOrEqual(2)
        // The photo, the two signatures and the logo of the ministry, not the one of the Région.
        ->and(substr_count($html, 'src="data:image/'))->toBe(4);
});

it('tells what the card still misses, and prints it with empty boxes', function () {
    $c = bookletApprentice();
    $this->company->update(['training_director' => null, 'phone' => null]);
    $this->actingAs(admin(twoFactor: true));

    $this->get("/admissions/candidatures/{$c->id}")->assertInertia(fn (AssertableInertia $p) => $p->where('candidature.student_card.missing', [
        'la photo', 'la signature du titulaire', 'le téléphone du centre', 'le nom de la direction du centre', 'la signature du centre', 'le logo du ministère',
    ]));
    $this->get("/admissions/candidatures/{$c->id}/carte-etudiant.pdf")->assertOk();
    expect(substr_count((string) $this->html, 'src="data:image/'))->toBe(0);
});

it('has no card without a contract', function () {
    $c = bookletApprentice();
    AlternanceContract::query()->where('candidature_id', $c->id)->delete();
    $this->actingAs(admin(twoFactor: true));

    $this->get("/admissions/candidatures/{$c->id}")->assertInertia(fn (AssertableInertia $p) => $p->where('candidature.student_card', null));
    $this->get("/admissions/candidatures/{$c->id}/carte-etudiant.pdf")->assertStatus(409);
    $this->post("/admissions/candidatures/{$c->id}/carte-etudiant/signature", ['drawing' => cardDrawing()])->assertStatus(409);
});

it('keeps one photo and one signature, a photo being an image and a signature being drawn', function () {
    $c = bookletApprentice();
    $this->actingAs(admin(twoFactor: true));
    $files = "/admissions/candidatures/{$c->id}/files";
    $sign = "/admissions/candidatures/{$c->id}/carte-etudiant/signature";
    foreach ([1, 2] as $i) {
        $this->post($files, ['kind' => 'card_photo', 'file' => UploadedFile::fake()->image("p{$i}.png", 30, 40)])->assertSessionHasNoErrors();
        $this->post($sign, ['drawing' => cardDrawing()])->assertSessionHasNoErrors();
    }
    $count = fn (string $kind) => CandidatureFile::query()->where('candidature_id', $c->id)->where('kind', $kind)->count();
    expect($count('card_photo'))->toBe(1)->and($count('card_signature'))->toBe(1);

    $pdf = UploadedFile::fake()->createWithContent('photo.pdf', "%PDF-1.4\n%%EOF\n");
    $this->post($files, ['kind' => 'card_photo', 'file' => $pdf])->assertSessionHasErrors(['file' => 'La photo est une image JPG ou PNG de 5 Mo au plus.']);
    $this->post($files, ['kind' => 'card_signature', 'file' => UploadedFile::fake()->image('s.png', 30, 40)])->assertSessionHasErrors('kind');
    $this->post($sign, ['drawing' => 'data:image/png;base64,AAAA'])->assertSessionHasErrors('drawing');

    // Seen by who sees the candidature; erased with its other files.
    $signature = CandidatureFile::query()->where('kind', 'card_signature')->sole();
    $this->get("{$files}/{$signature->id}")->assertOk()->assertHeader('Content-Type', 'image/png');
});

it('lets a reader print the card but not sign it, and hides it out of his scope', function () {
    $c = bookletApprentice();
    $this->actingAs(adUser(['admissions.candidatures.view' => null]));
    $this->get("/admissions/candidatures/{$c->id}/carte-etudiant.pdf")->assertOk();
    $this->post("/admissions/candidatures/{$c->id}/carte-etudiant/signature", ['drawing' => cardDrawing()])->assertForbidden();

    $this->actingAs(adUser(['crm.opportunities.view' => null]))->get("/admissions/candidatures/{$c->id}/carte-etudiant.pdf")->assertNotFound();
});
