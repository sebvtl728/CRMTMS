<?php

use App\Modules\Catalogue\Training;
use App\Modules\Catalogue\TrainingUsage;
use App\Modules\Core\References\CapFormationReferenceSeeder;
use App\Modules\Core\References\ReferenceItem;
use App\Modules\Core\Tenancy\Tenant;
use App\Modules\Core\Tenancy\TenantContext;
use App\Modules\Crm\CrmServiceProvider;
use App\Modules\Crm\Organisations\Organisation;
use App\Modules\Crm\Partners\PartnerOffer;
use App\Modules\Crm\Partners\PartnerSale;
use App\Modules\Crm\Support\LinkedData;
use Illuminate\Database\QueryException;

beforeEach(function () {
    CrmServiceProvider::registerReferenceUsage();
    CapFormationReferenceSeeder::run(tenant());
});

it('refuses a share mode without its value', function () {
    expect(fn () => partnerOffer(['share_mode' => 'amount', 'share_rate_bp' => null]))->toThrow(QueryException::class);
});

it('refuses invoicing by the partner on a subcontracting', function () {
    expect(fn () => partnerOffer(['invoiced_by' => 'partner']))->toThrow(QueryException::class);
});

it('keeps offers and sales inside their organisme', function () {
    $sale = partnerSale(partnerOffer(['direction' => 'resale', 'invoiced_by' => 'partner']));
    $other = Tenant::factory()->create();
    app(TenantContext::class)->run($other, function () {
        expect(PartnerOffer::query()->count())->toBe(0)->and(PartnerSale::query()->count())->toBe(0);
    });
    expect($sale->fresh()->offer->direction)->toBe('resale');
});

it('declares the training and the client fiche as used', function () {
    $training = Training::query()->create(['title' => 'Hygiène', 'das_id' => ReferenceItem::query()->where('list', 'das')->value('id')]);
    $offer = partnerOffer(['training_id' => $training->id]);
    $client = Organisation::create(['name' => 'Client']);
    partnerSale($offer, ['organisation_id' => $client->id]);

    expect(TrainingUsage::isUsed($training->id))->toBeTrue()
        ->and(LinkedData::any($client))->toBeTrue();
});
