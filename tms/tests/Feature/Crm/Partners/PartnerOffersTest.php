<?php

use App\Modules\Core\References\CapFormationReferenceSeeder;
use App\Modules\Core\References\ReferenceItem;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Crm\CrmServiceProvider;
use App\Modules\Crm\Organisations\Organisation;
use App\Modules\Crm\Partners\PartnerOffer;

beforeEach(function () {
    CrmServiceProvider::registerReferenceUsage();
    CapFormationReferenceSeeder::run(tenant());
});

/** @return array<string, mixed> */
function poInput(array $overrides = []): array
{
    return [
        'organisation_id' => partnerOrganisation('Form+')->id, 'direction' => 'subcontracting', 'invoiced_by' => 'us',
        'label' => 'Management de proximité', 'training_id' => null,
        'das_id' => ReferenceItem::query()->where('list', ReferenceList::Das)->value('id'),
        'unit_id' => ReferenceItem::query()->where('list', ReferenceList::PartnerUnit)->orderBy('position')->value('id'),
        'unit_price' => '1 800,00', 'share_mode' => 'percent', 'share_rate' => '25', 'share_amount' => null,
        ...$overrides,
    ];
}

it('creates a partner offer in cents and basis points', function () {
    $this->actingAs(direction(twoFactor: true))->post('/crm/partners/offers', poInput())->assertRedirect()->assertSessionHasNoErrors();
    $offer = PartnerOffer::sole();
    expect($offer->unit_price_cents)->toBe(180000)->and($offer->share_rate_bp)->toBe(2500)->and($offer->share_amount_cents)->toBeNull();
});

it('reads a share amount and a decimal rate', function () {
    $this->actingAs(direction(twoFactor: true))->post('/crm/partners/offers', poInput(['share_mode' => 'amount', 'share_amount' => '900,50', 'share_rate' => '12,5']))->assertSessionHasNoErrors();
    expect(PartnerOffer::sole()->share_amount_cents)->toBe(90050)->and(PartnerOffer::sole()->share_rate_bp)->toBeNull();
});

it('refuses an entreprise that is not a partner', function () {
    $client = Organisation::create(['name' => 'Client']);
    $this->actingAs(direction(twoFactor: true))->post('/crm/partners/offers', poInput(['organisation_id' => $client->id]))->assertSessionHasErrors('organisation_id');
});

it('always invoices a subcontracting itself', function () {
    $this->actingAs(direction(twoFactor: true))->post('/crm/partners/offers', poInput(['invoiced_by' => 'partner']))->assertSessionHasNoErrors();
    expect(PartnerOffer::sole()->invoiced_by)->toBe('us');
});

it('leaves the offers to the « Tout » scope', function () {
    $this->actingAs(chargeRelations())->post('/crm/partners/offers', poInput())->assertForbidden();
});

it('never changes a past sale when the offer changes', function () {
    $offer = partnerOffer();
    $sale = partnerSale($offer);
    $this->actingAs(direction(twoFactor: true))->put("/crm/partners/offers/{$offer->id}", poInput(['organisation_id' => $offer->organisation_id, 'unit_price' => '2000']))->assertSessionHasNoErrors();
    expect($offer->fresh()->unit_price_cents)->toBe(200000)->and($sale->fresh()->unit_price_cents)->toBe(180000);
});

it('archives an offer in use instead of deleting it', function () {
    $used = partnerOffer();
    partnerSale($used);
    $free = partnerOffer();
    $this->actingAs(direction(twoFactor: true));
    $this->delete("/crm/partners/offers/{$used->id}")->assertRedirect();
    $this->delete("/crm/partners/offers/{$free->id}")->assertRedirect();
    expect($used->fresh()->archived_at)->not->toBeNull()->and($used->fresh()->trashed())->toBeFalse()
        ->and(PartnerOffer::withTrashed()->find($free->id)->trashed())->toBeTrue();
});
