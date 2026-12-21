<?php

use App\Modules\Catalogue\CatalogueServiceProvider;
use App\Modules\Catalogue\Training;
use App\Modules\Catalogue\TrainingModule;
use App\Modules\Catalogue\Trainings;
use App\Modules\Core\Companies\Company;
use App\Modules\Core\Documents\PdfRenderer;
use App\Modules\Core\References\CapFormationReferenceSeeder;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Crm\CrmServiceProvider;
use App\Modules\Crm\Organisations\Organisation;
use App\Modules\Crm\Quotes\Quote;
use App\Modules\Crm\Quotes\QuoteFreezer;
use App\Modules\Crm\Quotes\QuotePdf;
use App\Modules\Crm\Quotes\QuoteStatus;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\RecordingPdfRenderer;

beforeEach(function () {
    CrmServiceProvider::registerReferenceUsage();
    CatalogueServiceProvider::registerReferenceUsage();
    CapFormationReferenceSeeder::run(tenant());
    $this->travelTo(CarbonImmutable::parse('2026-11-14 10:00', 'Europe/Paris'));
});

/**
 * @param  array<string, mixed>  $attributes
 * @return array{0: Training, 1: list<TrainingModule>}
 */
function qcTraining(array $attributes = []): array
{
    $training = Training::query()->create([
        'title' => 'Cuisine collective',
        'das_id' => crmItem(ReferenceList::Das, 'Hôtellerie-restauration')->id,
        ...$attributes,
    ]);
    $modules = [];
    foreach (['Hygiène', 'Allergènes', 'Traçabilité'] as $position => $title) {
        $modules[] = TrainingModule::query()->create(['training_id' => $training->id, 'position' => $position, 'title' => $title]);
    }

    return [$training, $modules];
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function qcLine(Training $training, array $overrides = []): array
{
    return [
        'training_id' => $training->id, 'label' => 'Cuisine', 'description' => null, 'quantity' => '1.00', 'unit' => 'stagiaire',
        'unit_price' => '1000.00', 'discount_percent' => '0.00', 'vat_rate' => '20.00', ...$overrides,
    ];
}

function qcFiche(string $code, string $title): void
{
    DB::table('rncp_certifications')->insert([
        'code' => $code, 'title' => $title, 'level' => 3, 'active' => true, 'end_on' => null,
        'nsf_codes' => '[]', 'blocks' => '[]', 'synced_at' => now(),
    ]);
}

// ------------------------------------------------------------ certification

it('prints the RNCP and RS codes of the training, with their title when the directory knows it', function () {
    $this->actingAs(chargeRelations());
    qcFiche('RNCP38430', 'Commis de cuisine');
    [$training] = qcTraining(['rncp_code' => 'RNCP38430', 'rs_code' => 'RS5000']);
    [$bare] = qcTraining(['title' => 'Sans code']);
    $quote = makeQuote(makeOpportunity(Organisation::query()->create(['name' => 'Le Bistrot'])), null, [
        qcLine($training), qcLine($bare, ['label' => 'Sans code']),
    ]);

    $html = app(QuotePdf::class)->html($quote);
    expect($html)->toContain('Certification : RNCP38430 - Commis de cuisine')->toContain('Certification : RS5000')
        ->and(substr_count($html, 'Certification :'))->toBe(2);

    $this->get("/crm/quotes/{$quote->id}")->assertInertia(fn (Assert $page) => $page
        ->where('quote.lines.0.certifications', ['RNCP38430 - Commis de cuisine', 'RS5000'])
        ->where('quote.lines.1.certifications', []));
    $this->get("/crm/quotes/{$quote->id}/edit")->assertInertia(fn (Assert $page) => $page
        ->where('options.training.0.certifications', ['RNCP38430 - Commis de cuisine', 'RS5000'])
        ->where('options.training.1.certifications', []));
});

it('follows the catalogue while the quote is a draft, then keeps what was printed when it was sent', function () {
    fakeImportDisk();
    app()->instance(PdfRenderer::class, new RecordingPdfRenderer);
    $this->actingAs(chargeRelations());
    [$training] = qcTraining(['rncp_code' => 'RNCP111']);
    $quote = makeQuote(makeOpportunity(Organisation::query()->create(['name' => 'Le Bistrot'])), null, [qcLine($training)]);
    $training->update(['rncp_code' => 'RNCP222']);

    app(QuoteFreezer::class)->freeze($quote);
    $quote->forceFill(['status' => QuoteStatus::Sent, 'sent_at' => now()])->save();
    $training->update(['rncp_code' => 'RNCP333']);

    expect($quote->lines()->sole()->certifications)->toBe(['RNCP222']);
    $this->get("/crm/quotes/{$quote->id}")->assertInertia(fn (Assert $page) => $page
        ->where('quote.lines.0.certifications', ['RNCP222']));
});

it('shows no code on a quote sent before the codes were printed', function () {
    $this->actingAs(chargeRelations());
    [$training] = qcTraining(['rncp_code' => 'RNCP111']);
    $quote = makeQuote(makeOpportunity(Organisation::query()->create(['name' => 'Le Bistrot'])), null, [qcLine($training)]);
    $quote->forceFill(['status' => QuoteStatus::Sent, 'sent_at' => now()])->save();

    $this->get("/crm/quotes/{$quote->id}")->assertInertia(fn (Assert $page) => $page
        ->where('quote.lines.0.certifications', []));
});

it('reads the certifications of any number of trainings in two queries', function () {
    $ids = array_map(fn (int $i) => qcTraining(['title' => "F{$i}", 'rncp_code' => "RNCP{$i}"])[0]->id, range(1, 6));
    DB::enableQueryLog();
    app(Trainings::class)->certifications($ids);

    expect(DB::getQueryLog())->toHaveCount(2);
});

// ------------------------------------------------------------ hidden modules

it('hides the chosen modules only, without touching the price nor the hours', function () {
    $this->actingAs(chargeRelations());
    $company = Company::factory()->default()->create();
    $opportunity = makeOpportunity(Organisation::query()->create(['name' => 'Le Bistrot']));
    [$training, [$hygiene, $allergens, $trace]] = qcTraining();

    $this->post('/crm/quotes', quotePayload($opportunity, $company, [
        quoteLine(['training_id' => $training->id, 'label' => 'Cuisine',
            'module_hours' => [$hygiene->id => '3,5', $allergens->id => '2'],
            'hidden_modules' => [$allergens->id, 'inconnu']]),
    ]))->assertSessionHasNoErrors();

    $quote = Quote::query()->sole();
    $line = $quote->lines()->sole();
    expect($line->modules)->toEqual([
        ['module_id' => $hygiene->id, 'title' => 'Hygiène', 'hours' => '3.50'],
        ['module_id' => $allergens->id, 'title' => 'Allergènes', 'hours' => '2.00', 'hidden' => true],
        ['module_id' => $trace->id, 'title' => 'Traçabilité', 'hours' => null],
    ])
        ->and($line->total_ht)->toBe('1000.00')
        ->and(app(QuotePdf::class)->html($quote))
        ->toContain('Hygiène')->toContain('Traçabilité')->not->toContain('Allergènes')
        ->toContain('Total de la formation : 5,5 h');

    $this->get("/crm/quotes/{$quote->id}")->assertInertia(fn (Assert $page) => $page
        ->where('quote.lines.0.modules', [
            ['title' => 'Hygiène', 'hours' => '3.50', 'hidden' => false],
            ['title' => 'Allergènes', 'hours' => '2.00', 'hidden' => true],
            ['title' => 'Traçabilité', 'hours' => null, 'hidden' => false],
        ])
        ->where('quote.lines.0.hours_total', '5.50'));
    $this->get("/crm/quotes/{$quote->id}/edit")->assertInertia(fn (Assert $page) => $page
        ->where('quote.lines.0.hidden_modules', [$allergens->id]));
});

it('prints no list when every module is hidden, and all of them again once shown', function () {
    $this->actingAs(chargeRelations());
    $company = Company::factory()->default()->create();
    $opportunity = makeOpportunity(Organisation::query()->create(['name' => 'Le Bistrot']));
    [$training, $modules] = qcTraining();
    $quote = makeQuote($opportunity, $company, [qcLine($training, ['hidden_modules' => array_column($modules, 'id')])]);

    expect(app(QuotePdf::class)->html($quote))->not->toContain('<ul class="modules">')->not->toContain('Hygiène')->not->toContain('Total de la formation');

    $this->put("/crm/quotes/{$quote->id}/edit", quotePayload($opportunity, $company, [
        quoteLine(['training_id' => $training->id, 'hidden_modules' => []]),
    ]))->assertRedirect()->assertSessionHasNoErrors();
    expect(app(QuotePdf::class)->html($quote->refresh()))->toContain('Hygiène')->toContain('Allergènes')->toContain('Traçabilité');
});

it('carries the choice over to a new version, a module added since being shown', function () {
    $this->actingAs(chargeRelations());
    [$training, [, $allergens]] = qcTraining();
    $quote = makeQuote(makeOpportunity(Organisation::query()->create(['name' => 'Le Bistrot'])), null, [
        qcLine($training, ['hidden_modules' => [$allergens->id]]),
    ]);
    TrainingModule::query()->create(['training_id' => $training->id, 'position' => 3, 'title' => 'Service']);

    $this->post("/crm/quotes/{$quote->id}/duplicate")->assertRedirect();

    $copy = Quote::query()->whereKeyNot($quote->id)->sole();
    expect(array_map(fn (array $m) => $m['hidden'] ?? false, $copy->lines()->sole()->modules))->toBe([false, true, false, false]);
});

it('refuses an invalid choice of modules in french', function () {
    $this->actingAs(chargeRelations());
    $company = Company::factory()->default()->create();
    $opportunity = makeOpportunity(Organisation::query()->create(['name' => 'Le Bistrot']));
    [$training] = qcTraining();

    $this->post('/crm/quotes', quotePayload($opportunity, $company, [
        quoteLine(['training_id' => $training->id, 'hidden_modules' => 'tous']),
        quoteLine(['training_id' => $training->id, 'hidden_modules' => [['x']]]),
    ]))->assertSessionHasErrors([
        'lines.0.hidden_modules' => 'Cette valeur n\'est pas valide.',
        'lines.1.hidden_modules.0' => 'Cette valeur n\'est pas valide.',
    ]);
});
