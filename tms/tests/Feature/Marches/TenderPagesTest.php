<?php

use App\Modules\Core\References\ReferenceList;
use App\Modules\Crm\Opportunities\Opportunity;
use App\Modules\Crm\Organisations\Organisation;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/Support/tenders.php';

beforeEach(function () {
    mkSetUp();
    $this->travelTo(CarbonImmutable::parse('2027-01-04 10:00', 'Europe/Paris'));
    $this->user = admin(twoFactor: true);
    $this->actingAs($this->user);
});

/** The « Appel d'offres » block of the opportunity page, as $user sees it. */
function tpBlock(string $opportunityId): ?array
{
    $blocks = test()->get("/crm/opportunities/{$opportunityId}")->assertOk()->viewData('page')['props']['blocks'];

    return collect($blocks)->firstWhere('key', 'marches.tender');
}

it('shows the appel d\'offres on its opportunity: consultation, deadline in Paris, lots, groupement and documents', function () {
    $tender = tdCreate();
    tdLot($tender, '1', '1000.00', 'Gagné');
    $this->post("/marches/tenders/{$tender->id}/members", [
        'organisation_id' => Organisation::query()->create(['name' => 'GRETA'])->id, 'role_id' => crmItem(ReferenceList::TenderRole, 'Co-traitant')->id, 'share' => '30',
    ])->assertSessionHasNoErrors();

    $block = tpBlock($tender->opportunity_id);

    expect($block['component'])->toBe('marches.tender')
        ->and($block['title'])->toBe('Appel d\'offres')
        ->and($block['props']['tender'])->toMatchArray([
            'id' => $tender->id, 'consultation_ref' => '2027-RGE-04', 'deadline_input' => '2027-01-15T12:00', 'deadline_label' => '15/01/2027 à 12:00',
        ])
        ->and($block['props']['lots'][0])->toMatchArray(['number' => '1', 'amount' => '1000,00', 'result' => 'Gagné'])
        ->and($block['props']['members'][0])->toMatchArray(['label' => 'GRETA', 'role' => 'Co-traitant', 'share' => '30.00'])
        ->and(count($block['props']['documents']))->toBe(7)
        ->and($block['props']['documents'][0])->toMatchArray(['label' => 'DC1', 'provided' => false, 'download_url' => null])
        ->and($block['props']['can_edit'])->toBeTrue()
        ->and($block['props']['commitment'])->toBeNull()
        ->and($block['props']['create_commitment_url'])->toBe("/marches/create?tender={$tender->id}")
        ->and($block['props']['options']['roles'])->toHaveCount(4);
});

it('offers « Créer l\'engagement » only on a won appel d\'offres to whoever manages the marchés, then links the engagement', function () {
    $tender = tdCreate();
    tdLot($tender, '1', '1000.00');
    expect(tpBlock($tender->opportunity_id)['props']['create_commitment_url'])->toBeNull();

    $seller = userWithPermissions(['crm.opportunities.view', 'crm.opportunities.update']);
    Opportunity::query()->whereKey($tender->opportunity_id)->update(['responsible_user_id' => $seller->id]);
    tdResultOf($tender, $tender->lots()->sole(), 'Gagné');
    $this->actingAs($seller);
    expect(tpBlock($tender->opportunity_id)['props'])->toMatchArray(['can_edit' => true, 'create_commitment_url' => null]);

    $this->actingAs($this->user);
    $this->post('/marches', [...mkData(), 'tender_id' => $tender->id])->assertSessionHasNoErrors();
    $props = tpBlock($tender->opportunity_id)['props'];
    expect($props['create_commitment_url'])->toBeNull()
        ->and($props['commitment']['url'])->toStartWith('/marches/');
});

it('offers to turn an open opportunity of a funder into an appel d\'offres, nothing on another', function () {
    $funded = makeOpportunity(Organisation::query()->findOrFail(mkBuyer()), ['stage_id' => pipelineStage('Étude')->id]);
    $other = makeOpportunity(Organisation::query()->create(['name' => 'Boulangerie']), ['stage_id' => pipelineStage('Étude')->id]);

    expect(tpBlock($funded->id))->toMatchArray(['component' => 'marches.tender-convert', 'props' => ['convert_url' => "/marches/opportunities/{$funded->id}/tender"]])
        ->and(tpBlock($other->id))->toBeNull();
});

it('opens the form of a new appel d\'offres with the funders, for whoever writes opportunities', function () {
    $buyer = mkBuyer();
    $this->get('/marches/tenders/create')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('marches/tenders/create')
        ->where('options.buyers.0.value', $buyer)
        ->has('options.das')
        ->has('options.users'));

    $this->actingAs(userWithPermissions(['crm.opportunities.view']))->get('/marches/tenders/create')->assertForbidden();
});

it('builds the opportunity page of an appel d\'offres in a bounded number of queries', function () {
    $tender = tdCreate();
    $count = function () use ($tender): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get("/crm/opportunities/{$tender->opportunity_id}")->assertOk();
        $n = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $n;
    };
    tdLot($tender, '1', '100.00');
    $this->post("/marches/tenders/{$tender->id}/members", [
        'organisation_id' => Organisation::query()->create(['name' => 'Membre 1'])->id, 'role_id' => crmItem(ReferenceList::TenderRole, 'Co-traitant')->id,
    ])->assertSessionHasNoErrors();
    $count();
    $one = $count();
    foreach (range(2, 12) as $i) {
        tdLot($tender, (string) $i, '100.00');
        $this->post("/marches/tenders/{$tender->id}/members", [
            'organisation_id' => Organisation::query()->create(['name' => "Membre {$i}"])->id, 'role_id' => crmItem(ReferenceList::TenderRole, 'Co-traitant')->id,
        ])->assertSessionHasNoErrors();
    }

    expect($count())->toBe($one);
});
