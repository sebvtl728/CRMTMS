<?php

use App\Exceptions\UserFacingHttpException;
use App\Modules\Marches\Links\SessionLinks;
use App\Modules\Marches\Orders\CommitmentOrder;
use App\Modules\Marches\Orders\OrderSessions;
use App\Modules\Marches\Orders\OrderWriter;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

require_once __DIR__.'/Support/marches.php';
require_once __DIR__.'/../Finance/Support/free.php';
require_once __DIR__.'/Support/billing.php';

beforeEach(function () {
    mkSetUp();
    $this->travelTo(CarbonImmutable::parse('2027-03-15 10:00', 'Europe/Paris'));
});

/** @return array<string, list<string>> */
function msoErrors(callable $fn): array
{
    try {
        $fn();
    } catch (ValidationException $e) {
        return $e->errors();
    }

    return [];
}

function msoSave($c, $lot, array $data = []): CommitmentOrder
{
    return app(OrderWriter::class)->save($c, ['lot_id' => $lot->id, 'number' => 'BC-S1', 'ordered_on' => '2027-01-05', 'sessions' => 11, ...$data], admin());
}

it('orders several sessions of a session lot and files each under the lot', function () {
    [$c, $lot] = msSessionLot();
    $a = plSession('2027-01-01', '2027-02-28');
    $b = plSession('2027-03-01', '2027-04-30');

    $order = msoSave($c, $lot, ['session_ids' => [$a->id, $b->id]]);

    expect($order->fresh()->sessions)->toBe(11)->and($order->fresh()->training_session_id)->toBeNull()
        ->and(OrderSessions::forOrders(collect([$order]))[$order->id])->toEqualCanonicalizing([$a->id, $b->id])
        ->and(app(SessionLinks::class)->lotsOf([$a->id, $b->id]))->toHaveKeys([$a->id, $b->id])
        ->and(array_keys(OrderSessions::orderOfSessions([$a->id, $b->id])))->toEqualCanonicalizing([$a->id, $b->id]);
});

it('adds a session later and removes a free one', function () {
    [$c, $lot] = msSessionLot();
    $a = plSession('2027-01-01', '2027-02-28');
    $b = plSession('2027-03-01', '2027-04-30');
    $order = msoSave($c, $lot, ['session_ids' => [$a->id]]);

    msoSave($c, $lot, ['id' => $order->id, 'session_ids' => [$b->id]]);

    expect(OrderSessions::forOrders(collect([$order]))[$order->id])->toBe([$b->id]);
});

it('refuses a session already targeted by another order', function () {
    [$c, $lot] = msSessionLot();
    $a = plSession('2027-01-01', '2027-02-28');
    msoSave($c, $lot, ['session_ids' => [$a->id]]);

    expect(msoErrors(fn () => msoSave($c, $lot, ['number' => 'BC-S2', 'session_ids' => [$a->id]]))['session_ids'][0])
        ->toBe(OrderWriter::SESSION_TAKEN);

    // A session targeted by a one-session order (M2) of an hour lot.
    $hours = mkCommitment(['reference' => 'H-1']);
    $other = plSession('2027-01-01', '2027-01-31');
    app(OrderWriter::class)->save($hours, ['lot_id' => mkLot($hours)->id, 'number' => 'BC-H', 'ordered_on' => '2027-01-05', 'session_id' => $other->id], admin());
    expect(msoErrors(fn () => msoSave($c, $lot, ['number' => 'BC-S3', 'session_ids' => [$other->id]]))['session_ids'][0])
        ->toBe(OrderWriter::SESSION_TAKEN);
});

it('refuses to remove an invoiced session or delete its order', function () {
    [$c, $lot] = msSessionLot();
    $a = plSession('2027-01-01', '2027-02-28');
    $order = msoSave($c, $lot, ['session_ids' => [$a->id]]);
    bqSettle($c, "lot:{$lot->id}:session:{$a->id}:session", 1, 'forfait');

    expect(msoErrors(fn () => msoSave($c, $lot, ['id' => $order->id, 'session_ids' => []]))['session_ids'][0])->toBe(OrderWriter::SESSION_INVOICED)
        ->and(fn () => app(OrderWriter::class)->delete($order->fresh(), admin()))->toThrow(ValidationException::class);
    expect($order->fresh()->trashed())->toBeFalse();
});

it('keeps one session per order on other lots', function () {
    $c = mkCommitment();
    $lot = mkLot($c);
    $a = plSession('2027-01-01', '2027-02-28');
    $b = plSession('2027-03-01', '2027-04-30');

    $order = app(OrderWriter::class)->save($c, ['lot_id' => $lot->id, 'number' => 'BC-1', 'ordered_on' => '2027-01-05', 'session_id' => $a->id, 'session_ids' => [$b->id], 'sessions' => 4], admin());

    expect($order->fresh()->training_session_id)->toBe($a->id)->and($order->fresh()->sessions)->toBeNull()
        ->and(OrderSessions::forOrders(collect([$order]))[$order->id])->toBe([$a->id]);
});

it('stores the bill-to organisation and freezes it once a session is invoiced', function () {
    [$c, $lot] = msSessionLot();
    $cpam = mkBuyer('CPAM de Loire-Atlantique');
    $a = plSession('2027-01-01', '2027-02-28');

    $order = msoSave($c, $lot, ['session_ids' => [$a->id], 'bill_to_organisation_id' => $cpam]);
    expect($order->fresh()->bill_to_organisation_id)->toBe($cpam);

    // The buyer itself is stored as none.
    msoSave($c, $lot, ['id' => $order->id, 'session_ids' => [$a->id], 'bill_to_organisation_id' => $c->buyer_organisation_id]);
    expect($order->fresh()->bill_to_organisation_id)->toBeNull();

    expect(msoErrors(fn () => msoSave($c, $lot, ['id' => $order->id, 'session_ids' => [$a->id], 'bill_to_organisation_id' => (string) Str::uuid7()]))['bill_to_organisation_id'][0])
        ->toBe('Choisissez un financeur de l\'annuaire.');

    msoSave($c, $lot, ['id' => $order->id, 'session_ids' => [$a->id], 'bill_to_organisation_id' => $cpam]);
    bqSettle($c, "lot:{$lot->id}:session:{$a->id}:session", 1, 'forfait');
    expect(msoErrors(fn () => msoSave($c, $lot, ['id' => $order->id, 'session_ids' => [$a->id], 'bill_to_organisation_id' => null]))['bill_to_organisation_id'][0])
        ->toBe(OrderWriter::BILL_TO_LOCKED);
});

it('refuses to detach from the lot a session of a multi-session order', function () {
    [$c, $lot] = msSessionLot();
    $a = plSession('2027-01-01', '2027-02-28');
    msoSave($c, $lot, ['session_ids' => [$a->id]]);

    expect(fn () => app(SessionLinks::class)->detach($a->id, admin()))->toThrow(UserFacingHttpException::class, 'Un bon de commande vise cette session.');
});
