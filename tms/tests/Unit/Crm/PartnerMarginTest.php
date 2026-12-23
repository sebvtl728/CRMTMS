<?php

use App\Modules\Crm\Partners\PartnerMargin;

it('computes the margin of the user example (1 500 € sold, 900 € share, 100 € fees)', function () {
    expect(PartnerMargin::of('1', 150000, 'amount', 90000, null, 10000, null))->toBe([
        'sale_cents' => 150000, 'planned_share_cents' => 90000, 'share_cents' => 90000,
        'planned_margin_cents' => 50000, 'margin_cents' => 50000, 'actual' => false,
        'markup_rate' => '33,3', 'margin_rate' => '50,0',
    ]);
});

it('computes a share by rate on the sale price', function () {
    $m = PartnerMargin::of('2', 180000, 'percent', null, 2500, 0, null);
    expect($m['sale_cents'])->toBe(360000)->and($m['share_cents'])->toBe(90000)->and($m['margin_cents'])->toBe(270000);
});

it('multiplies an amount share by the quantity', function () {
    expect(PartnerMargin::of('1.5', 100000, 'amount', 40000, null, 0, null)['share_cents'])->toBe(60000);
});

it('leaves the margin rate empty when nothing is paid', function () {
    expect(PartnerMargin::of('1', 100000, 'amount', 0, null, 0, null)['margin_rate'])->toBeNull()
        ->and(PartnerMargin::of('1', 0, 'amount', 0, null, 0, null)['markup_rate'])->toBeNull();
});

it('rounds half cents up', function () {
    expect(PartnerMargin::of('1', 10001, 'percent', null, 3333, 0, null)['share_cents'])->toBe(3333)
        ->and(PartnerMargin::of('1', 150, 'percent', null, 5000, 0, null)['share_cents'])->toBe(75)
        ->and(PartnerMargin::of('1', 15, 'percent', null, 5000, 0, null)['share_cents'])->toBe(8);
});

it('uses the actual share once known', function () {
    $m = PartnerMargin::of('1', 150000, 'amount', 90000, null, 10000, 95000);
    expect($m['margin_cents'])->toBe(45000)->and($m['planned_margin_cents'])->toBe(50000)
        ->and($m['actual'])->toBeTrue()->and($m['share_cents'])->toBe(95000);
});
