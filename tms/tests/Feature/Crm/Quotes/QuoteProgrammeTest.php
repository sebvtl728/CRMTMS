<?php

use App\Exceptions\UserFacingHttpException;
use App\Modules\Catalogue\Training;
use App\Modules\Catalogue\TrainingModule;
use App\Modules\Core\Companies\Company;
use App\Modules\Core\Documents\PdfRenderer;
use App\Modules\Core\Documents\PdfSource;
use App\Modules\Core\References\CapFormationReferenceSeeder;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Core\Signatures\SignatureMail;
use App\Modules\Core\Signatures\SignatureRequest;
use App\Modules\Core\Signatures\Signatures;
use App\Modules\Core\Tenancy\TenantStorage;
use App\Modules\Crm\CrmServiceProvider;
use App\Modules\Crm\Organisations\Organisation;
use App\Modules\Crm\Quotes\Quote;
use App\Modules\Crm\Quotes\QuotePdf;
use App\Modules\Crm\Quotes\QuoteWriter;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\Support\RecordingPdfRenderer;

beforeEach(function () {
    CrmServiceProvider::registerReferenceUsage();
    CapFormationReferenceSeeder::run(tenant());
    fakeImportDisk();
    Mail::fake();
    $this->renderer = new RecordingPdfRenderer;
    app()->instance(PdfRenderer::class, $this->renderer);
    $this->travelTo(CarbonImmutable::parse('2026-11-14 10:00', 'Europe/Paris'));
});

/** A training of 7 h / 2 jours with a module of 7 h. */
function qpTraining(string $title): Training
{
    $training = Training::query()->create([
        'title' => $title,
        'das_id' => crmItem(ReferenceList::Das, 'Hôtellerie-restauration')->id,
        'duration_hours' => '7.00',
        'duration_days' => '2.00',
    ]);
    TrainingModule::query()->create(['training_id' => $training->id, 'position' => 0, 'title' => "Module de {$title}", 'duration_hours' => '7.00']);

    return $training;
}

/** @return array<string, mixed> */
function qpLine(?Training $training, string $label = 'Ligne'): array
{
    return [
        'training_id' => $training?->id, 'label' => $label, 'description' => null, 'quantity' => '1.00', 'unit' => 'stagiaire',
        'unit_price' => '1000.00', 'discount_percent' => '0.00', 'vat_rate' => '20.00',
    ];
}

function qpCompany(?string $terms = 'Article 1 : paiement à 30 jours.'): Company
{
    return Company::factory()->default()->create(['name' => 'CAP FORMATION', 'quote_prefix' => 'CF', 'quote_terms' => $terms]);
}

it('previews the quote, then the programme without hours of each training once, in the order of the lines, then the terms', function () {
    $company = qpCompany();
    $haccp = qpTraining('HACCP');
    $pms = qpTraining('Plan de maîtrise');
    $opportunity = makeOpportunity(Organisation::query()->create(['name' => 'Le Bistrot']));
    $quote = makeQuote($opportunity, $company, [qpLine($haccp), qpLine(null, 'Frais'), qpLine($pms), qpLine($haccp, 'Encore HACCP')]);

    expect(app(QuotePdf::class)->render($quote))->toBe('%PDF-1.7 fusion 1')
        ->and($this->renderer->merges)->toBe([['devis', 'programme:HACCP', 'programme:Plan de maîtrise', 'cgv']]);

    $devis = (string) $this->renderer->htmlOf('devis');
    $terms = (string) $this->renderer->htmlOf('cgv');
    expect($devis)->not->toContain('Conditions générales de vente')->not->toContain('Article 1')->toContain('BROUILLON')
        ->and($terms)->toContain('Article 1 : paiement à 30 jours.')->not->toContain('Bon pour accord')->toContain('BROUILLON')
        ->and((string) $this->renderer->htmlOf('programme:HACCP'))->toContain('Module de HACCP')
        ->not->toContain('7 h')->not->toContain('2 jour')->not->toContain('Durée');
});

it('leaves the modules hidden on the quote out of the joined programme, unless another line of the training prints them', function () {
    $company = qpCompany();
    $haccp = qpTraining('HACCP');
    $first = TrainingModule::query()->where('training_id', $haccp->id)->sole();
    $second = TrainingModule::query()->create(['training_id' => $haccp->id, 'position' => 1, 'title' => 'Plan de nettoyage', 'content' => 'Produits et dosages']);
    $opportunity = makeOpportunity(Organisation::query()->create(['name' => 'Le Bistrot']));
    $programme = function (array ...$hidden) use ($opportunity, $company, $haccp): string {
        $this->renderer->html = [];
        app(QuotePdf::class)->render(makeQuote($opportunity, $company, array_map(fn (array $ids) => [...qpLine($haccp), 'hidden_modules' => $ids], $hidden)));

        return (string) $this->renderer->htmlOf('programme:HACCP');
    };

    expect($programme([$second->id]))->toContain('Module de HACCP')->not->toContain('Plan de nettoyage')->not->toContain('Produits et dosages')
        // Every module hidden: no empty « Contenu » section.
        ->and($programme([$first->id, $second->id]))->not->toContain('Module de HACCP')->not->toContain('<h2>Contenu</h2>')
        // One programme for two lines: hidden only when both hide it.
        ->and($programme([$second->id], [$first->id]))->toContain('Module de HACCP')->toContain('Plan de nettoyage')
        ->and($programme([$second->id], [$first->id, $second->id]))->toContain('Module de HACCP')->not->toContain('Plan de nettoyage');
});

it('previews a quote without any training line as one document, as before', function () {
    $company = qpCompany();
    $opportunity = makeOpportunity(Organisation::query()->create(['name' => 'Le Bistrot']));
    $quote = makeQuote($opportunity, $company, [qpLine(null, 'Frais')]);

    expect(app(QuotePdf::class)->render($quote))->toBe('%PDF-1.7 devis')
        ->and($this->renderer->merges)->toBe([])
        ->and($this->renderer->html)->toHaveCount(1)
        ->and($this->renderer->html[0])->toContain('Bon pour accord')->toContain('Article 1 : paiement à 30 jours.');
});

it('joins the programme without terms when the company has none', function () {
    $company = qpCompany(null);
    $haccp = qpTraining('HACCP');
    $opportunity = makeOpportunity(Organisation::query()->create(['name' => 'Le Bistrot']));
    $quote = makeQuote($opportunity, $company, [qpLine($haccp)]);

    app(QuotePdf::class)->render($quote);

    expect($this->renderer->merges)->toBe([['devis', 'programme:HACCP']]);
});

it('archives the joined document when the quote is sent, and an online signature keeps the programmes and the terms', function () {
    $this->actingAs(chargeRelations());
    qpCompany();
    $haccp = qpTraining('HACCP');
    $quote = sendableQuote('Étude');
    app(QuoteWriter::class)->update($quote, [
        'contact_person_id' => $quote->contact_person_id, 'issued_on' => '2026-11-14', 'valid_until' => '2026-12-14', 'notes' => null,
        'lines' => [qpLine($haccp)],
    ]);

    $this->post("/crm/quotes/{$quote->id}/send", quoteMessage())->assertSessionHasNoErrors();

    $quote->refresh();
    $disk = Storage::disk(TenantStorage::DISK);
    expect($this->renderer->merges[0])->toBe(['devis', 'programme:HACCP', 'cgv'])
        ->and($disk->get((string) $quote->pdf_path))->toBe('%PDF-1.7 fusion 1');
    $source = PdfSource::parse((string) $disk->get(PdfSource::pathFor((string) $quote->pdf_path)));
    expect($source?->hasSlot())->toBeTrue()
        ->and($source?->html)->not->toContain('Conditions générales de vente')
        ->and(array_map(fn (array $a) => $disk->get($a['path']), $source->appendices ?? []))->toBe(['%PDF-1.7 programme:HACCP', '%PDF-1.7 cgv']);

    $this->post("/crm/quotes/{$quote->id}/signature", ['email' => 'lea.durand@example.test'])->assertSessionHasNoErrors();
    $request = SignatureRequest::query()->where('subject_type', 'quote')->sole();
    app(Signatures::class)->sendCode($request);
    preg_match('/\b(\d{6})\b/', Mail::sent(SignatureMail::class)->last()->text, $m);
    app(Signatures::class)->sign($request->fresh(), $m[1], sigDrawing(), '203.0.113.7', 'Firefox');

    expect(end($this->renderer->merges))->toBe(['devis', 'programme:HACCP', 'cgv', 'preuve'])
        ->and(Quote::query()->find($quote->id)?->signed_path)->not->toBeNull();
});

it('refuses to sign when a joined document was altered', function () {
    $this->actingAs(chargeRelations());
    qpCompany();
    $haccp = qpTraining('HACCP');
    $quote = sendableQuote('Étude');
    app(QuoteWriter::class)->update($quote, [
        'contact_person_id' => $quote->contact_person_id, 'issued_on' => '2026-11-14', 'valid_until' => '2026-12-14', 'notes' => null,
        'lines' => [qpLine($haccp)],
    ]);
    $this->post("/crm/quotes/{$quote->id}/send", quoteMessage())->assertSessionHasNoErrors();
    $quote->refresh();
    $disk = Storage::disk(TenantStorage::DISK);
    $source = PdfSource::parse((string) $disk->get(PdfSource::pathFor((string) $quote->pdf_path)));
    $disk->put($source->appendices[0]['path'], '%PDF-1.7 autre chose');

    $this->post("/crm/quotes/{$quote->id}/signature", ['email' => 'lea.durand@example.test'])->assertSessionHasNoErrors();
    $request = SignatureRequest::query()->where('subject_type', 'quote')->sole();
    app(Signatures::class)->sendCode($request);
    preg_match('/\b(\d{6})\b/', Mail::sent(SignatureMail::class)->last()->text, $m);

    expect(fn () => app(Signatures::class)->sign($request->fresh(), $m[1], sigDrawing(), '203.0.113.7', 'Firefox'))
        ->toThrow(UserFacingHttpException::class);
    expect($request->fresh()->status)->toBe('pending');
});
