<?php

use App\Modules\Core\References\CapFormationReferenceSeeder;
use App\Modules\Crm\CrmServiceProvider;
use App\Modules\Crm\Organisations\Organisation;
use App\Modules\Crm\Partners\PartnerSale;
use App\Modules\Crm\Partners\PartnerSaleListQuery;

beforeEach(function () {
    CrmServiceProvider::registerReferenceUsage();
    CapFormationReferenceSeeder::run(tenant());
});

it('records a sale from an offer and computes its planned margin', function () {
    $offer = partnerOffer();
    $client = Organisation::create(['name' => 'Hôtel du Lac']);
    $this->actingAs($user = direction(twoFactor: true))->post('/crm/partners/sales', [
        'partner_offer_id' => $offer->id, 'organisation_id' => $client->id, 'performed_on' => '2026-12-10',
        'quantity' => '2', 'fees' => '100,00',
    ])->assertRedirect()->assertSessionHasNoErrors();

    $sale = PartnerSale::sole();
    expect($sale->unit_price_cents)->toBe(180000)->and($sale->share_rate_bp)->toBe(2500)
        ->and($sale->responsible_user_id)->toBe($user->id)->and($sale->direction)->toBe('subcontracting');
    $row = PartnerSaleListQuery::rows(PartnerSaleListQuery::build(PartnerSaleListQuery::filters(['from' => '2026-12-01', 'to' => '2026-12-31']), $user))[0];
    expect($row['margin_cents'])->toBe(260000)->and($row['actual'])->toBeFalse()->and($row['client'])->toBe('Hôtel du Lac');
});

it('requires the client of a subcontracting', function () {
    $this->actingAs(direction(twoFactor: true))->post('/crm/partners/sales', [
        'partner_offer_id' => partnerOffer()->id, 'performed_on' => '2026-12-10', 'quantity' => '1',
    ])->assertSessionHasErrors('organisation_id');
});

it('records the actual share of the partner', function () {
    $sale = partnerSale(partnerOffer(['share_mode' => 'amount', 'share_rate_bp' => null, 'share_amount_cents' => 90000, 'unit_price_cents' => 150000]), ['fees_cents' => 10000]);
    $this->actingAs(direction(twoFactor: true))->put("/crm/partners/sales/{$sale->id}/actual", ['actual_share' => '950', 'actual_reference' => 'F-12'])->assertSessionHasNoErrors();
    expect($sale->fresh()->actual_share_cents)->toBe(95000)->and($sale->fresh()->actual_reference)->toBe('F-12');
});

it('derives the commission from the amount received from a reseller', function () {
    $sale = partnerSale(partnerOffer(['direction' => 'resale', 'invoiced_by' => 'partner', 'unit_price_cents' => 150000, 'share_rate_bp' => 2000]));
    $this->actingAs($user = direction(twoFactor: true));
    $this->put("/crm/partners/sales/{$sale->id}/actual", ['received' => '1 300,00'])->assertSessionHasNoErrors();
    expect($sale->fresh()->actual_share_cents)->toBe(20000);
    $this->put("/crm/partners/sales/{$sale->id}/actual", ['received' => '1 600,00'])->assertSessionHasErrors('received');
});

it('filters the sales and totals them', function () {
    $a = partnerOffer();
    $b = partnerOffer(['direction' => 'resale', 'invoiced_by' => 'partner', 'organisation_id' => partnerOrganisation('Revendeur', 'reseller')->id]);
    partnerSale($a);
    partnerSale($b, ['performed_on' => '2026-12-20']);
    partnerSale($a, ['performed_on' => '2026-11-20']);
    $user = direction();

    $query = PartnerSaleListQuery::build(PartnerSaleListQuery::filters(['from' => '2026-12-01', 'to' => '2026-12-31']), $user);
    $totals = PartnerSaleListQuery::totals($query);
    expect($totals['count'])->toBe(2)->and($totals['sale_cents'])->toBe(360000)
        ->and($totals['margin_cents'])->toBe(270000)->and($totals['us_margin_cents'])->toBe(135000)->and($totals['partner_margin_cents'])->toBe(135000)
        ->and(PartnerSaleListQuery::build(PartnerSaleListQuery::filters(['from' => '2026-12-01', 'to' => '2026-12-31', 'direction' => 'resale']), $user)->count())->toBe(1)
        ->and(PartnerSaleListQuery::build(PartnerSaleListQuery::filters(['from' => '2026-12-01', 'to' => '2026-12-31', 'partner' => $a->organisation_id]), $user)->count())->toBe(1);
});

it('answers 404 for a sale outside the scope', function () {
    $sale = partnerSale(partnerOffer(), ['responsible_user_id' => direction()->id]);
    $this->actingAs(chargeRelations())->put("/crm/partners/sales/{$sale->id}/actual", ['actual_share' => '1'])->assertNotFound();
});

it('exports the sales to Excel', function () {
    partnerSale(partnerOffer());
    $this->actingAs(direction(twoFactor: true))->get('/crm/partners/export?from=2026-12-01&to=2026-12-31')->assertOk()
        ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
});

it('deletes a sale', function () {
    $sale = partnerSale(partnerOffer());
    $this->actingAs(direction(twoFactor: true))->delete("/crm/partners/sales/{$sale->id}")->assertRedirect();
    expect(PartnerSale::query()->count())->toBe(0);
});
