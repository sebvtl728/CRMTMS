<?php

use App\Modules\Core\References\CapFormationReferenceSeeder;
use App\Modules\Crm\CrmServiceProvider;
use App\Modules\Crm\Organisations\Organisation;
use App\Modules\Crm\Partners\PartnerSaleListQuery;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    CrmServiceProvider::registerReferenceUsage();
    CapFormationReferenceSeeder::run(tenant());
});

function pqCount(callable $fn): int
{
    DB::flushQueryLog();
    DB::enableQueryLog();
    $fn();
    $n = count(DB::getQueryLog());
    DB::disableQueryLog();

    return $n;
}

it('lists the sales with a number of queries independent of their number', function () {
    $user = direction();
    $run = fn () => PartnerSaleListQuery::rows(PartnerSaleListQuery::build(PartnerSaleListQuery::filters(['from' => '2026-12-01', 'to' => '2026-12-31']), $user));
    $make = function (int $n): void {
        for ($i = 0; $i < $n; $i++) {
            partnerSale(partnerOffer(), ['organisation_id' => Organisation::create(['name' => "Client {$i}"])->id]);
        }
    };
    $make(3);
    $run();
    $small = pqCount($run);
    $make(15);
    $large = pqCount($run);

    expect($large)->toBe($small);
});
