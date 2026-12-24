<?php

use App\Modules\Core\References\CapFormationReferenceSeeder;
use App\Modules\Crm\CrmServiceProvider;
use App\Modules\Crm\Permissions;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    CrmServiceProvider::registerReferenceUsage();
    CapFormationReferenceSeeder::run(tenant());
});

it('shows the partners screen to the direction', function () {
    $offer = partnerOffer();
    partnerSale($offer, ['performed_on' => now('Europe/Paris')->toDateString()]);
    $this->actingAs(direction(twoFactor: true))->get('/crm/partners')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('crm/partners/index')
        ->has('sale_rows', 1)
        ->has('offer_rows', 1)
        ->where('totals.count', 1)
        ->where('totals.margin_cents', 135000)
        ->has('partner_options', 1)
        ->has('unit_options', 3)
        ->where('can.manage', true)->where('can.manage_offers', true)->where('can.export', true)->where('can.delete_offers', false));
});

it('refuses the screen without the right', function () {
    $this->actingAs(userWithPermissions([Permissions::FICHES_VIEW]))->get('/crm/partners')->assertForbidden();
});

it('leaves the offers to the « Tout » scope', function () {
    $this->actingAs(chargeRelations())->get('/crm/partners')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('can.manage', true)->where('can.manage_offers', false));
});
