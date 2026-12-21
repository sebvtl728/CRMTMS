<?php

use App\Modules\Catalogue\CatalogueServiceProvider;
use App\Modules\Catalogue\Training;
use App\Modules\Catalogue\TrainingModule;
use App\Modules\Core\Companies\Company;
use App\Modules\Core\References\CapFormationReferenceSeeder;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Crm\CrmServiceProvider;
use App\Modules\Crm\Organisations\Organisation;
use App\Modules\Crm\Quotes\Quote;
use App\Modules\Crm\Quotes\QuotePdf;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    CrmServiceProvider::registerReferenceUsage();
    CatalogueServiceProvider::registerReferenceUsage();
    CapFormationReferenceSeeder::run(tenant());
    $this->travelTo(CarbonImmutable::parse('2026-11-14 10:00', 'Europe/Paris'));
});

/**
 * A training with three modules; catalogue durations (17,75 h, 13,25 h,
 * none) chosen to be recognisable, so that their absence can be proven.
 *
 * @return array{0: Training, 1: list<TrainingModule>}
 */
function qmTraining(): array
{
    $training = Training::query()->create([
        'title' => 'Cuisine collective',
        'das_id' => crmItem(ReferenceList::Das, 'Hôtellerie-restauration')->id,
        'price_company' => '1200.00',
    ]);
    $modules = [];
    foreach ([['Hygiène', '17.75'], ['Plan de maîtrise sanitaire', '13.25'], ['Traçabilité', null]] as $position => [$title, $hours]) {
        $modules[] = TrainingModule::query()->create([
            'training_id' => $training->id, 'position' => $position, 'title' => $title, 'duration_hours' => $hours,
        ]);
    }

    return [$training, $modules];
}

it('stores the hours typed per module with the catalogue titles, never changing the catalogue', function () {
    $this->actingAs(chargeRelations());
    $company = Company::factory()->default()->create();
    $opportunity = makeOpportunity(Organisation::query()->create(['name' => 'Le Bistrot']));
    [$training, [$hygiene, $pms, $trace]] = qmTraining();
    $before = TrainingModule::query()->orderBy('position')->get(['id', 'title', 'duration_hours', 'updated_at'])->toArray();

    $this->post('/crm/quotes', quotePayload($opportunity, $company, [
        quoteLine(['training_id' => $training->id, 'label' => 'Cuisine', 'module_hours' => [
            $hygiene->id => '3,5', $pms->id => '', $trace->id => '2', 'inconnu' => '9',
        ]]),
        quoteLine(['label' => 'Frais de déplacement']),
    ]))->assertSessionHasNoErrors();

    $lines = Quote::query()->sole()->lines()->get();
    expect($lines[0]->modules)->toEqual([
        ['module_id' => $hygiene->id, 'title' => 'Hygiène', 'hours' => '3.50'],
        ['module_id' => $pms->id, 'title' => 'Plan de maîtrise sanitaire', 'hours' => null],
        ['module_id' => $trace->id, 'title' => 'Traçabilité', 'hours' => '2.00'],
    ])
        ->and($lines[0]->quantity)->toBe('1.00')
        ->and($lines[0]->unit_price)->toBe('1000.00')
        ->and($lines[1]->modules)->toBeNull()
        ->and(TrainingModule::query()->orderBy('position')->get(['id', 'title', 'duration_hours', 'updated_at'])->toArray())->toBe($before);
});

it('offers every module in the form, the catalogue hours as a hint, and the typed hours on edit', function () {
    $this->actingAs(chargeRelations());
    $opportunity = makeOpportunity(Organisation::query()->create(['name' => 'Le Bistrot']));
    Company::factory()->default()->create();
    [$training, [$hygiene, $pms, $trace]] = qmTraining();
    $quote = makeQuote($opportunity, null, [[
        'training_id' => $training->id, 'label' => 'Cuisine', 'description' => null, 'quantity' => '1.00', 'unit' => 'stagiaire',
        'unit_price' => '1000.00', 'discount_percent' => '0.00', 'vat_rate' => '20.00', 'module_hours' => [$pms->id => '4.00'],
    ]]);

    $this->get("/crm/quotes/{$quote->id}/edit")->assertInertia(fn (Assert $page) => $page
        ->where('quote.lines.0.module_hours', [$pms->id => '4.00'])
        ->where('options.training.0.modules', [
            ['id' => $hygiene->id, 'title' => 'Hygiène', 'duration_hours' => '17.75'],
            ['id' => $pms->id, 'title' => 'Plan de maîtrise sanitaire', 'duration_hours' => '13.25'],
            ['id' => $trace->id, 'title' => 'Traçabilité', 'duration_hours' => null],
        ]));

    $this->get("/crm/opportunities/{$opportunity->id}/quotes/create")->assertInertia(fn (Assert $page) => $page
        ->where('options.training.0.modules.0.duration_hours', '17.75'));
});

it('shows on the pdf and the quote page every module with the typed hours only, and their total', function () {
    $this->actingAs(chargeRelations());
    $opportunity = makeOpportunity(Organisation::query()->create(['name' => 'Le Bistrot']));
    [$training, [$hygiene, $pms, $trace]] = qmTraining();
    $quote = makeQuote($opportunity, null, [[
        'training_id' => $training->id, 'label' => 'Cuisine', 'description' => null, 'quantity' => '1.00', 'unit' => 'stagiaire',
        'unit_price' => '1000.00', 'discount_percent' => '0.00', 'vat_rate' => '20.00',
        'module_hours' => [$hygiene->id => '3.50', $trace->id => '2.00'],
    ]]);

    $html = app(QuotePdf::class)->html($quote);
    expect($html)
        ->toContain('Hygiène')->toContain('3,5 h')
        ->toContain('Plan de maîtrise sanitaire')
        ->toContain('Traçabilité')->toContain('2 h')
        ->toContain('Total : 5,5 h')
        ->not->toContain('17,75')->not->toContain('17.75')
        ->not->toContain('13,25')->not->toContain('13.25');

    $this->get("/crm/quotes/{$quote->id}")
        ->assertInertia(fn (Assert $page) => $page
            ->where('quote.lines.0.modules', [
                ['title' => 'Hygiène', 'hours' => '3.50', 'hidden' => false],
                ['title' => 'Plan de maîtrise sanitaire', 'hours' => null, 'hidden' => false],
                ['title' => 'Traçabilité', 'hours' => '2.00', 'hidden' => false],
            ])
            ->where('quote.lines.0.hours_total', '5.50'))
        ->assertDontSee('17.75')->assertDontSee('13.25');
});

it('prints the modules without any hour nor total when none is typed', function () {
    $opportunity = makeOpportunity(Organisation::query()->create(['name' => 'Le Bistrot']));
    [$training] = qmTraining();
    $quote = makeQuote($opportunity, null, [[
        'training_id' => $training->id, 'label' => 'Cuisine', 'description' => null, 'quantity' => '1.00', 'unit' => 'stagiaire',
        'unit_price' => '1000.00', 'discount_percent' => '0.00', 'vat_rate' => '20.00',
    ]]);

    expect(app(QuotePdf::class)->html($quote))
        ->toContain('Hygiène')->toContain('Traçabilité')
        ->not->toContain('Total :')->not->toContain('17,75')->not->toContain('13,25');
});

it('refuses an invalid number of hours in french', function () {
    $this->actingAs(chargeRelations());
    $company = Company::factory()->default()->create();
    $opportunity = makeOpportunity(Organisation::query()->create(['name' => 'Le Bistrot']));
    [$training, [$hygiene, $pms, $trace]] = qmTraining();

    $this->post('/crm/quotes', quotePayload($opportunity, $company, [
        quoteLine(['training_id' => $training->id, 'module_hours' => [$hygiene->id => 'trois', $pms->id => '10000', $trace->id => '1,555']]),
    ]))->assertSessionHasErrors([
        "lines.0.module_hours.{$hygiene->id}" => 'Indiquez un nombre d\'heures, par exemple 3 ou 3,5.',
        "lines.0.module_hours.{$pms->id}" => 'Le nombre d\'heures ne peut pas dépasser 9 999,99.',
        "lines.0.module_hours.{$trace->id}" => 'Indiquez un nombre d\'heures, par exemple 3 ou 3,5.',
    ]);
    expect(Quote::query()->count())->toBe(0);
});

it('carries the hours over to a new version, with the titles of the catalogue as they are now', function () {
    $this->actingAs(chargeRelations());
    $opportunity = makeOpportunity(Organisation::query()->create(['name' => 'Le Bistrot']));
    [$training, [$hygiene, $pms]] = qmTraining();
    $quote = makeQuote($opportunity, null, [[
        'training_id' => $training->id, 'label' => 'Cuisine', 'description' => null, 'quantity' => '1.00', 'unit' => 'stagiaire',
        'unit_price' => '1000.00', 'discount_percent' => '0.00', 'vat_rate' => '20.00',
        'module_hours' => [$hygiene->id => '3.50', $pms->id => '1.00'],
    ]]);
    $hygiene->update(['title' => 'Hygiène alimentaire']);
    $added = TrainingModule::query()->create(['training_id' => $training->id, 'position' => 3, 'title' => 'Allergènes', 'duration_hours' => '7.00']);

    $this->post("/crm/quotes/{$quote->id}/duplicate")->assertRedirect();

    $modules = Quote::query()->whereKeyNot($quote->id)->sole()->lines()->sole()->modules;
    expect($modules)->toHaveCount(4)
        ->and($modules[0])->toEqual(['module_id' => $hygiene->id, 'title' => 'Hygiène alimentaire', 'hours' => '3.50'])
        ->and($modules[1]['hours'])->toBe('1.00')
        ->and($modules[3])->toEqual(['module_id' => $added->id, 'title' => 'Allergènes', 'hours' => null]);
});

it('keeps no module on a free line nor on a training without module', function () {
    $opportunity = makeOpportunity(Organisation::query()->create(['name' => 'Le Bistrot']));
    $bare = Training::query()->create(['title' => 'Sans module', 'das_id' => crmItem(ReferenceList::Das, 'Hôtellerie-restauration')->id]);
    $quote = makeQuote($opportunity, null, [
        ['training_id' => $bare->id, 'label' => 'Sans module', 'description' => null, 'quantity' => '1.00', 'unit' => 'stagiaire',
            'unit_price' => '1000.00', 'discount_percent' => '0.00', 'vat_rate' => '20.00'],
        ['training_id' => null, 'label' => 'Libre', 'description' => null, 'quantity' => '1.00', 'unit' => 'forfait',
            'unit_price' => '100.00', 'discount_percent' => '0.00', 'vat_rate' => '20.00', 'module_hours' => ['x' => '3.00']],
    ]);

    expect($quote->lines()->get()->pluck('modules')->all())->toBe([null, null]);
});
