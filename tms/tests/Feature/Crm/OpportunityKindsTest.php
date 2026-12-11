<?php

use App\Modules\Core\References\CapFormationReferenceSeeder;
use App\Modules\Core\References\ReferenceItem;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Crm\CrmServiceProvider;
use App\Modules\Crm\Opportunities\Opportunity;
use App\Modules\Crm\Opportunities\OpportunityStage;
use App\Modules\Crm\Organisations\Organisation;
use App\Modules\Crm\Public\OpportunityKinds;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    CrmServiceProvider::registerReferenceUsage();
    CapFormationReferenceSeeder::run(tenant());
    // A list of stages of the test kind alone: no kind declared by a module, no delivered tender stage.
    OpportunityKinds::flush();
    ReferenceItem::query()->where('list', ReferenceList::TenderStage)->forceDelete();
    OpportunityKinds::register('kind_test', 'Type de test', ReferenceList::TenderStage);
    foreach ([['Veille', 10, null], ['Déposé', 60, null], ['Gagné', 100, 'won'], ['Perdu', 0, 'lost']] as $i => [$label, $probability, $outcome]) {
        ReferenceItem::query()->create(['list' => ReferenceList::TenderStage, 'code' => 'k-'.$i, 'label' => $label, 'position' => $i + 1,
            'is_active' => true, 'meta' => ['probability' => $probability, 'outcome' => $outcome]]);
    }
});

afterEach(fn () => OpportunityKinds::flush());

function kindStage(string $label): ReferenceItem
{
    return crmItem(ReferenceList::TenderStage, $label);
}

function kindOpportunity(): Opportunity
{
    return makeOpportunity(Organisation::query()->create(['name' => 'Région']), ['kind' => 'kind_test', 'stage_id' => kindStage('Veille')->id]);
}

it('maps each kind to its stage list, standard and unknown kinds to the pipeline', function () {
    expect(OpportunityKinds::stagesOf('kind_test'))->toBe(ReferenceList::TenderStage)
        ->and(OpportunityKinds::stagesOf('standard'))->toBe(ReferenceList::PipelineStage)
        ->and(OpportunityKinds::stagesOf('nope'))->toBe(ReferenceList::PipelineStage)
        ->and(array_column(OpportunityKinds::options(), 'value'))->toBe(['standard', 'kind_test'])
        ->and(ReferenceList::TenderStage->hasProbability())->toBeTrue()
        ->and(ReferenceList::TenderStage->hasQuoteStage())->toBeFalse();
});

it('keeps a standard opportunity on the pipeline stages', function () {
    $opportunity = makeOpportunity(Organisation::query()->create(['name' => 'Bistrot']));

    expect($opportunity->kind)->toBe('standard')
        ->and(fn () => app(OpportunityStage::class)->move($opportunity, kindStage('Déposé'), null, null, null))
        ->toThrow(ValidationException::class, 'Cette étape n\'existe pas.');
});

it('creates and moves an opportunity of a kind only on its own stages', function () {
    expect(fn () => makeOpportunity(Organisation::query()->create(['name' => 'X']), ['kind' => 'kind_test']))
        ->toThrow(ValidationException::class, 'Cette étape n\'existe pas.');

    $opportunity = kindOpportunity();
    expect($opportunity->probability)->toBe(10);

    $this->actingAs(chargeRelations())->postJson("/crm/opportunities/{$opportunity->id}/stage", ['stage_id' => pipelineStage('Proposition')->id])
        ->assertJsonValidationErrors('stage_id');
    $this->post("/crm/opportunities/{$opportunity->id}/stage", ['stage_id' => kindStage('Déposé')->id])->assertSessionHasNoErrors();
    expect($opportunity->fresh()->stage_id)->toBe(kindStage('Déposé')->id)
        ->and($opportunity->fresh()->probability)->toBe(60);

    $this->post("/crm/opportunities/{$opportunity->id}/stage", ['stage_id' => kindStage('Perdu')->id, 'loss_reason_id' => crmItem(ReferenceList::LossReason, 'Prix')->id])->assertSessionHasNoErrors();
    expect($opportunity->fresh()->lost_on)->not->toBeNull();
});

it('offers and closes with the stages of the list asked', function () {
    expect(array_column(OpportunityStage::options(null, ReferenceList::TenderStage), 'label'))->toBe(['Veille', 'Déposé', 'Gagné', 'Perdu'])
        ->and(OpportunityStage::closingStage('won', ReferenceList::TenderStage)?->id)->toBe(kindStage('Gagné')->id)
        ->and(OpportunityStage::closingStage('won')?->id)->toBe(pipelineStage('Gagné')->id);
});

it('never advances an opportunity of another kind to the quote stage', function () {
    $opportunity = kindOpportunity();

    expect(app(OpportunityStage::class)->advanceTo($opportunity, OpportunityStage::quoteStage()))->toBeFalse()
        ->and($opportunity->fresh()->stage_id)->toBe(kindStage('Veille')->id);
});
