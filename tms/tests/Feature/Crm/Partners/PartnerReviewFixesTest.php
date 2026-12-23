<?php

use App\Modules\Core\References\CapFormationReferenceSeeder;
use App\Modules\Crm\CrmServiceProvider;
use App\Modules\Crm\Dashboard\DashboardFilters;
use App\Modules\Crm\Dashboard\Indicators;
use App\Modules\Crm\Organisations\Organisation;
use App\Modules\Crm\Partners\PartnerSale;
use App\Modules\Crm\Partners\PartnerSummary;
use App\Modules\Crm\Public\FicheBlocks;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    CrmServiceProvider::registerReferenceUsage();
    CapFormationReferenceSeeder::run(tenant());
});

function prToday(): string
{
    return CarbonImmutable::now('Europe/Paris')->toDateString();
}

it('refuses to change the partner, direction or unit of a used offer', function () {
    $offer = partnerOffer();
    partnerSale($offer);
    $other = partnerOrganisation('Autre', 'subcontractor');
    $this->actingAs(direction(twoFactor: true))->put("/crm/partners/offers/{$offer->id}", [
        'organisation_id' => $other->id, 'direction' => 'subcontracting', 'label' => $offer->label, 'unit_id' => $offer->unit_id,
        'unit_price' => '1 800,00', 'share_mode' => 'percent', 'share_rate' => '25',
    ])->assertSessionHasErrors('organisation_id');
    expect($offer->fresh()->organisation_id)->not->toBe($other->id);
});

it('clears the actual share when the amounts of a sale change', function () {
    $offer = partnerOffer(['direction' => 'resale', 'invoiced_by' => 'partner', 'unit_price_cents' => 100000]);
    $sale = partnerSale($offer, ['actual_share_cents' => 20000, 'actual_reference' => 'F-1']);
    $this->actingAs(direction(twoFactor: true))->put("/crm/partners/sales/{$sale->id}", [
        'partner_offer_id' => $offer->id, 'performed_on' => '2026-12-10', 'quantity' => '1', 'unit_price' => '100,00',
    ])->assertSessionHasNoErrors();
    expect($sale->fresh()->actual_share_cents)->toBeNull()->and($sale->fresh()->actual_reference)->toBeNull();
});

it('keeps the actual share when only the notes change', function () {
    $offer = partnerOffer();
    $sale = partnerSale($offer, ['actual_share_cents' => 50000]);
    $this->actingAs(direction(twoFactor: true))->put("/crm/partners/sales/{$sale->id}", [
        'partner_offer_id' => $offer->id, 'organisation_id' => Organisation::create(['name' => 'C'])->id, 'performed_on' => '2026-12-10', 'quantity' => '1', 'notes' => 'ok',
    ])->assertSessionHasNoErrors();
    expect($sale->fresh()->actual_share_cents)->toBe(50000);
});

it('lists the last five sales of the month on the home page', function () {
    $offer = partnerOffer();
    foreach (range(1, 6) as $i) {
        partnerSale($offer, ['performed_on' => prToday()]);
    }
    expect(PartnerSummary::forMonth(direction(), CarbonImmutable::now('Europe/Paris'))['latest'])->toHaveCount(5);
});

it('lets a manager with the « Tout » scope choose the responsible', function () {
    $commercial = chargeRelations();
    $this->actingAs(direction(twoFactor: true))->post('/crm/partners/sales', [
        'partner_offer_id' => partnerOffer()->id, 'organisation_id' => Organisation::create(['name' => 'C'])->id,
        'performed_on' => '2026-12-10', 'quantity' => '1', 'responsible_user_id' => $commercial->id,
    ])->assertSessionHasNoErrors();
    expect(PartnerSale::sole()->responsible_user_id)->toBe($commercial->id);
});

it('keeps an « own » manager as the responsible of his sales', function () {
    $me = chargeRelations();
    $this->actingAs($me)->post('/crm/partners/sales', [
        'partner_offer_id' => partnerOffer()->id, 'organisation_id' => Organisation::create(['name' => 'C'])->id,
        'performed_on' => '2026-12-10', 'quantity' => '1', 'responsible_user_id' => direction()->id,
    ]);
    expect(PartnerSale::sole()->responsible_user_id)->toBe($me->id);
});

it('hides the sales of others from an « own » user everywhere', function () {
    $offer = partnerOffer();
    $sale = partnerSale($offer, ['performed_on' => prToday(), 'responsible_user_id' => direction()->id]);
    $me = chargeRelations();
    $now = CarbonImmutable::now('Europe/Paris');

    $this->actingAs($me)->get('/crm/partners')->assertInertia(fn (Assert $p) => $p->has('sale_rows', 0)->where('totals.count', 0));
    expect(Indicators::get('crm.partner_margin')->value(DashboardFilters::from(['preset' => 'this_month'], CarbonImmutable::now(), 'month'), $me)->value)->toBe(0)
        ->and(PartnerSummary::forMonth($me, $now)['count'])->toBe(0)
        ->and(collect(FicheBlocks::for('organisation', $offer->organisation_id, $me))->firstWhere('key', 'crm.partner')['rows'][0]['meta'])->toContain('0,00');
    $this->actingAs($me)->put("/crm/partners/sales/{$sale->id}", ['partner_offer_id' => $offer->id, 'performed_on' => '2026-12-10', 'quantity' => '1'])->assertNotFound();
    $this->actingAs($me)->delete("/crm/partners/sales/{$sale->id}")->assertNotFound();
});

it('offers the clients of the visible sales as a filter', function () {
    $client = Organisation::create(['name' => 'Hôtel du Lac']);
    partnerSale(partnerOffer(), ['performed_on' => prToday(), 'organisation_id' => $client->id]);
    $this->actingAs(direction(twoFactor: true))->get('/crm/partners?organisation='.$client->id)->assertInertia(fn (Assert $p) => $p
        ->where('client_options.0.label', 'Hôtel du Lac')->where('filters.organisation', $client->id)->has('sale_rows', 1)
        ->has('user_options'));
});
