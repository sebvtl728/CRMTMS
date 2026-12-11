<?php

use App\Modules\Core\References\CapFormationReferenceSeeder;
use App\Modules\Core\References\ReferenceItem;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Crm\CrmServiceProvider;
use App\Modules\Crm\Dashboard\CommercialSummary;
use App\Modules\Crm\Dashboard\DashboardFilters;
use App\Modules\Crm\Dashboard\Indicators;
use App\Modules\Crm\Opportunities\Opportunity;
use App\Modules\Crm\Opportunities\OpportunityStage;
use App\Modules\Crm\Organisations\Organisation;
use App\Modules\Crm\Public\OpportunityBlocks;
use App\Modules\Crm\Public\OpportunityKinds;
use App\Modules\Crm\Public\OpportunityStageChanged;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Event;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    CrmServiceProvider::registerReferenceUsage();
    CapFormationReferenceSeeder::run(tenant());
    // A list of stages of the test kind alone: no kind declared by a module, no delivered tender stage.
    OpportunityKinds::flush();
    ReferenceItem::query()->where('list', ReferenceList::TenderStage)->forceDelete();
    $this->travelTo(CarbonImmutable::parse('2026-11-18 10:00', 'Europe/Paris'));
    OpportunityKinds::register('kind_test', 'Appel de test', ReferenceList::TenderStage, fn () => true);
    foreach ([['Veille', 10, null], ['Go', 20, null], ['Déposé', 60, null], ['Gagné', 100, 'won'], ['Perdu', 0, 'lost']] as $i => [$label, $probability, $outcome]) {
        ReferenceItem::query()->create(['list' => ReferenceList::TenderStage, 'code' => 'ks-'.$i, 'label' => $label, 'position' => $i + 1,
            'is_active' => true, 'meta' => ['probability' => $probability, 'outcome' => $outcome]]);
    }
});

afterEach(function () {
    OpportunityKinds::flush();
    OpportunityBlocks::flush();
});

function ksStage(string $label): ReferenceItem
{
    return crmItem(ReferenceList::TenderStage, $label);
}

function ksTender(string $name = 'Région', string $stage = 'Veille'): Opportunity
{
    return makeOpportunity(Organisation::query()->create(['name' => $name]), ['kind' => 'kind_test', 'stage_id' => ksStage($stage)->id, 'amount' => 5000]);
}

/** @return list<string> */
function ksColumns(TestResponse $response): array
{
    return collect($response->assertOk()->original->getData()['page']['props']['columns'])->pluck('stage.label')->all();
}

it('shows the kanban of a kind with its own columns, the default kanban without it', function () {
    $tender = ksTender();
    makeOpportunity(Organisation::query()->create(['name' => 'Bistrot']));
    $this->actingAs(chargeRelations());

    expect(ksColumns($this->get('/crm/opportunities/kanban?kind=kind_test')))->toBe(['Veille', 'Go', 'Déposé', 'Gagné', 'Perdu']);
    $cards = collect($this->get('/crm/opportunities/kanban?kind=kind_test')->original->getData()['page']['props']['columns'])->flatMap(fn ($c) => $c['cards'])->pluck('id')->all();
    expect($cards)->toBe([$tender->id]);

    $default = $this->get('/crm/opportunities/kanban');
    expect(ksColumns($default))->toBe(['Nouveau', 'Contacté', 'Étude', 'Proposition', 'Négociation', 'Gagné', 'Perdu'])
        ->and(collect($default->original->getData()['page']['props']['columns'])->flatMap(fn ($c) => $c['cards'])->pluck('id')->all())->not->toContain($tender->id);
    $default->assertInertia(fn (Assert $page) => $page->where('filters.kind', null)
        ->where('options.kind', [['value' => 'standard', 'label' => 'Opportunité'], ['value' => 'kind_test', 'label' => 'Appel de test']]));
});

it('offers to create each creatable kind from the pipeline view as from the list', function () {
    OpportunityKinds::register('kind_test', 'Appel de test', ReferenceList::TenderStage, fn () => true, '/test/creer');
    $this->actingAs(chargeRelations());

    $list = $this->get('/crm/opportunities')->original->getData()['page']['props'];
    $this->get('/crm/opportunities/kanban')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('creatable_kinds', $list['creatable_kinds'])
        ->where('can.create', true));
    expect(collect($list['creatable_kinds'])->pluck('value')->all())->toContain('kind_test');
});

it('filters the list on a kind and lists every kind without filter', function () {
    $tender = ksTender();
    $standard = makeOpportunity(Organisation::query()->create(['name' => 'Bistrot']));
    $this->actingAs(chargeRelations());

    $ids = fn (string $url) => collect($this->get($url)->assertOk()->original->getData()['page']['props']['opportunities']['data'])->pluck('id')->sort()->values()->all();

    expect($ids('/crm/opportunities?kind=kind_test'))->toBe([$tender->id])
        ->and($ids('/crm/opportunities?kind=standard'))->toBe([$standard->id])
        ->and($ids('/crm/opportunities'))->toBe(collect([$tender->id, $standard->id])->sort()->values()->all());
});

it('shows the stages of its kind and the blocks other modules declare on the page of an opportunity', function () {
    $tender = ksTender();
    OpportunityBlocks::register('test.block', fn (string $id) => $id === $tender->id ? ['title' => 'Bloc', 'component' => 'test-block', 'props' => ['x' => 1]] : null);

    $this->actingAs(chargeRelations())->get("/crm/opportunities/{$tender->id}")
        ->assertInertia(fn (Assert $page) => $page
            ->where('opportunity.kind', 'kind_test')
            ->where('opportunity.kind_label', 'Appel de test')
            ->where('stages.0.label', 'Veille')
            ->has('stages', 5)
            ->where('blocks', [['key' => 'test.block', 'title' => 'Bloc', 'component' => 'test-block', 'props' => ['x' => 1]]]));
});

it('announces each stage change once, never a move to the same stage', function () {
    Event::fake([OpportunityStageChanged::class]);
    $tender = ksTender();

    app(OpportunityStage::class)->move($tender, ksStage('Déposé'), null, null, null);
    app(OpportunityStage::class)->move($tender, ksStage('Déposé'), null, null, null);

    Event::assertDispatchedTimes(OpportunityStageChanged::class, 1);
    Event::assertDispatched(OpportunityStageChanged::class, fn (OpportunityStageChanged $e) => $e->opportunityId === $tender->id
        && $e->kind === 'kind_test' && $e->fromStageId === ksStage('Veille')->id && $e->toStageId === ksStage('Déposé')->id && $e->outcome === null);
});

it('refuses a quote on an opportunity of another kind', function () {
    expect(fn () => makeQuote(ksTender()))
        ->toThrow(ValidationException::class, 'Un appel d\'offres n\'a pas de devis : déposez le BPU dans ses pièces.');
});

it('counts a fiche reaching the second stage of a kind as a lead', function () {
    $tender = ksTender();
    app(OpportunityStage::class)->move($tender, ksStage('Go'), null, null, null);
    ksTender('Département');

    $indicator = Indicators::get('crm.leads');
    expect($indicator->value(DashboardFilters::from([], CarbonImmutable::now(), $indicator->tab()), chargeRelations())->value)->toBe(1);
});

it('keeps a won or lost opportunity of a kind out of the open pipeline', function () {
    $won = ksTender('A', 'Déposé');
    app(OpportunityStage::class)->move($won, ksStage('Gagné'), null, null, null);
    ksTender('B', 'Déposé');
    Opportunity::query()->update(['expected_close_on' => '2026-11-25']);

    expect(CommercialSummary::for(chargeRelations(), CarbonImmutable::now())['pipeline']['count'])->toBe(1);
});
