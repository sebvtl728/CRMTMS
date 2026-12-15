<?php

use App\Modules\Core\References\ReferenceList;
use App\Modules\Finance\Public\InvoicedElsewhere;
use App\Modules\Marches\Billing\MarketSessions;
use App\Modules\Marches\Links\SessionLinks;
use App\Modules\Marches\MarchesServiceProvider;
use Carbon\CarbonImmutable;

require_once __DIR__.'/Support/marches.php';
require_once __DIR__.'/../Finance/Support/free.php';
require_once __DIR__.'/Support/billing.php';

beforeEach(function () {
    mkSetUp();
    $this->travelTo(CarbonImmutable::parse('2027-03-15 10:00', 'Europe/Paris'));
});

it('declares the sessions of a session lot invoiced elsewhere, not those of an hour lot', function () {
    [, $lot] = msSessionLot();
    [$session] = msSession($lot);
    $hours = mkCommitment(['reference' => 'H-1']);
    $hourSession = plSession('2027-01-01', '2027-01-31');
    app(SessionLinks::class)->attach(mkLot($hours), $hourSession->id, admin());

    expect(MarketSessions::invoicedElsewhere([$session->id, $hourSession->id]))
        ->toBe([$session->id => 'Facturé par le marché n° MOAIJ-2027 – lot 1']);
});

it('is declared to Finance by the module', function () {
    InvoicedElsewhere::flush();
    (new MarchesServiceProvider(app()))->boot();
    [, $lot] = msSessionLot();
    [$session] = msSession($lot);

    expect(InvoicedElsewhere::sessionsOf([$session->id]))->toHaveKey($session->id);
});
