<?php

use App\Modules\Core\References\CapFormationReferenceSeeder;
use App\Modules\Crm\CrmServiceProvider;
use App\Modules\Crm\Partners\PartnerMargin;
use App\Modules\Crm\Partners\PartnerSale;

beforeEach(function () {
    CrmServiceProvider::registerReferenceUsage();
    CapFormationReferenceSeeder::run(tenant());
});

it('sums in SQL exactly what PartnerMargin computes', function () {
    $percent = partnerOffer();
    $amount = partnerOffer(['share_mode' => 'amount', 'share_rate_bp' => null, 'share_amount_cents' => 90050, 'unit_price_cents' => 150001]);
    partnerSale($percent, ['quantity' => '2.5', 'fees_cents' => 1001]);
    partnerSale($percent, ['unit_price_cents' => 10001, 'share_rate_bp' => 3333]);
    partnerSale($amount, ['quantity' => '1.25', 'fees_cents' => 10000]);
    partnerSale($amount, ['actual_share_cents' => 95000]);
    partnerSale($percent, ['unit_price_cents' => 15, 'share_rate_bp' => 5000]);

    $sql = PartnerMargin::sql();
    $sums = PartnerSale::query()->selectRaw("sum({$sql['sale']}) as sale, sum({$sql['share']}) as share, sum({$sql['margin']}) as margin")->first();
    $php = PartnerSale::query()->get()->map(fn (PartnerSale $s) => PartnerMargin::forSale($s));

    expect((int) $sums->sale)->toBe($php->sum('sale_cents'))
        ->and((int) $sums->share)->toBe($php->sum('share_cents'))
        ->and((int) $sums->margin)->toBe($php->sum('margin_cents'));
});
