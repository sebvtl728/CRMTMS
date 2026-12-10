<?php

use App\Modules\Core\Access\AccessScope;
use App\Modules\Core\Todo\TodoSources;
use App\Modules\Marches\Alerts\CommitmentAlerts;
use App\Modules\Marches\Commitments\PublicCommitment;
use App\Modules\Marches\MarchesSettings;
use App\Modules\Marches\Permissions;
use App\Modules\Marches\Todo\MarchesTodo;

require_once __DIR__.'/Support/marches.php';

beforeEach(function () {
    mkSetUp();
    $this->travelTo('2027-06-01 10:00:00');
});

/** @return list<string> */
function alLabels(PublicCommitment $c): array
{
    return array_column(CommitmentAlerts::for(PublicCommitment::query()->whereKey($c->id)->get())[$c->id], 'label');
}

it('alerts on places over the lot and hours over the order', function () {
    $c = mkCommitment();
    $lot = mkLot($c, 1);
    [$session, $seances] = cnSession(['2026-09-02', '2026-09-03']);
    [$a, $b] = cnFunded($c, $lot, $session, ['A', 'B']);
    cnPresent($seances, $a);
    cnPresent($seances, $b);
    cnOrder($c, $lot, $session, ['number' => 'BC-001', 'places' => 2, 'hours' => '10', 'amount' => null]);

    expect(alLabels($c))->toBe([
        'Lot 1 : 1 place de plus que le lot',
        'BC-001 : 2 h de plus que commandé',
    ]);
});

it('alerts on an amount over the order and over the maximum of the commitment', function () {
    $c = mkCommitment(['max_amount' => '100,00']);
    $lot = mkLot($c, null);
    [$session, $seances] = cnSession(['2026-09-02', '2026-09-03', '2026-09-04']);
    [$a] = cnFunded($c, $lot, $session, ['A']);
    cnPresent($seances, $a);
    cnOrder($c, $lot, $session, ['number' => 'BC-001', 'places' => null, 'hours' => null, 'amount' => '120,00']);

    // 9 h × 15,00 € = 135,00 €
    expect(alLabels($c))->toBe([
        'Marché : 35,00 € de plus que le montant maximum',
        'BC-001 : 15,00 € de plus que commandé',
    ]);
});

it('keeps an overrun 90 days after the end of the commitment, no longer', function () {
    $c = mkCommitment(['starts_on' => '2026-01-01', 'ends_on' => '2027-03-03']);
    $lot = mkLot($c, 0);
    [$session] = cnSession();
    cnFunded($c, $lot, $session, ['A']);

    expect(alLabels($c))->toBe(['Lot 1 : 1 place de plus que le lot']);
    $this->travelTo('2027-06-02 10:00:00');
    expect(alLabels($c))->toBe([]);
});

it('warns of the end of the commitment or of an order within the notice', function () {
    $c = mkCommitment(['ends_on' => '2027-06-11']);
    $lot = mkLot($c, null);
    cnOrder($c, $lot, null, ['number' => 'BC-007', 'places' => null, 'hours' => null, 'amount' => null, 'starts_on' => '2027-05-01', 'ends_on' => '2027-06-05']);

    expect(alLabels($c))->toBe(['Fin du marché dans 10 jours', 'Fin de BC-007 dans 4 jours']);

    MarchesSettings::setEndingNoticeDays(7);
    expect(alLabels($c))->toBe(['Fin de BC-007 dans 4 jours']);
});

it('stores the notice from 1 to 365 days, 30 by default', function () {
    expect(MarchesSettings::endingNoticeDays())->toBe(30);
    $this->actingAs(admin(twoFactor: true));

    $this->put('/admin/marches-settings', ['ending_notice_days' => 0])->assertSessionHasErrors(['ending_notice_days' => 'Le préavis est un nombre de jours de 1 à 365.']);
    $this->put('/admin/marches-settings', ['ending_notice_days' => 45])->assertRedirect();
    expect(MarchesSettings::endingNoticeDays())->toBe(45);
    $this->get('/admin/marches-settings')->assertOk();
});

it('counts in « À traiter » the commitments with an alert of their responsible only', function () {
    MarchesTodo::register();
    $responsible = l2User([Permissions::VIEW => AccessScope::All]);
    $other = l2User([Permissions::VIEW => AccessScope::All]);
    $c = mkCommitment(['ends_on' => '2027-06-11']);
    $c->forceFill(['responsible_user_id' => $responsible->id])->save();
    mkCommitment(['reference' => 'CALME', 'responsible_user_id' => $responsible->id]);

    $row = fn ($user) => collect(TodoSources::for($user))->firstWhere('key', 'marches.alerts');

    expect($row($responsible))->toMatchArray(['group' => 'Marchés', 'count' => 1, 'url' => '/marches?alerte=1&miens=1'])
        ->and($row($other)['count'] ?? 0)->toBe(0);
});
