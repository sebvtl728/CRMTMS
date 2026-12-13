<?php

use App\Exceptions\UserFacingHttpException;
use App\Modules\Core\Access\AccessScope;
use App\Modules\Marches\Commitments\CommitmentSessionLink;
use App\Modules\Marches\Commitments\CommitmentWriter;
use App\Modules\Marches\Links\SessionLinks;
use App\Modules\Marches\Orders\CommitmentOrder;
use App\Modules\Marches\Orders\OrderWriter;
use App\Modules\Marches\Permissions;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

require_once __DIR__.'/Support/marches.php';

beforeEach(function () {
    mkSetUp();
});

/** @param array<string, mixed> $overrides */
function mkOrderData(string $lotId, array $overrides = []): array
{
    return ['lot_id' => $lotId, 'number' => 'BC-001', 'ordered_on' => '2027-01-10', 'session_id' => null,
        'places' => 12, 'hours' => '420', 'amount' => '6 300,00', 'starts_on' => null, 'ends_on' => null, 'notes' => null, ...$overrides];
}

/** @return array<string, list<string>> */
function mkOrderErrors(callable $fn): array
{
    try {
        $fn();
    } catch (ValidationException $e) {
        return $e->errors();
    }

    return [];
}

it('creates an order of a lot and files its session under the lot', function () {
    $c = mkCommitment();
    $lot = mkLot($c);
    $session = l2Session();

    $order = app(OrderWriter::class)->save($c, mkOrderData($lot->id, ['session_id' => $session->id]), admin());

    expect($order->fresh())->number->toBe('BC-001')->places->toBe(12)->hours->toBe('420.00')->amount->toBe('6300.00')
        ->training_session_id->toBe($session->id)
        ->and(CommitmentSessionLink::query()->where('training_session_id', $session->id)->value('lot_id'))->toBe($lot->id);
});

it('keeps the link when the session is already filed under the same lot', function () {
    $c = mkCommitment();
    $lot = mkLot($c);
    $session = l2Session();
    app(SessionLinks::class)->attach($lot, $session->id, admin());

    app(OrderWriter::class)->save($c, mkOrderData($lot->id, ['session_id' => $session->id]), admin());

    expect(CommitmentSessionLink::query()->where('training_session_id', $session->id)->count())->toBe(1);
});

it('refuses a session filed under another lot, a second order on a session and a number used in the commitment', function () {
    $c = mkCommitment();
    $lot = mkLot($c);
    $other = app(CommitmentWriter::class)->saveLot($c, ['number' => '2', 'title' => 'Lot 2'], admin());
    $session = l2Session();
    app(SessionLinks::class)->attach($other, $session->id, admin());
    $writer = app(OrderWriter::class);

    expect(mkOrderErrors(fn () => $writer->save($c, mkOrderData($lot->id, ['session_id' => $session->id]), admin())))
        ->toBe(['session_id' => ['Cette session est rattachée à un autre lot.']]);

    $free = l2Session();
    $writer->save($c, mkOrderData($lot->id, ['session_id' => $free->id]), admin());
    expect(mkOrderErrors(fn () => $writer->save($c, mkOrderData($lot->id, ['number' => 'BC-002', 'session_id' => $free->id]), admin())))
        ->toBe(['session_id' => ['Cette session a déjà un bon de commande.']])
        ->and(mkOrderErrors(fn () => $writer->save($c, mkOrderData($other->id), admin())))
        ->toBe(['number' => ['Ce numéro de bon de commande existe déjà pour ce marché.']]);
});

it('validates in French', function () {
    $c = mkCommitment();
    $lot = mkLot($c);
    $errors = mkOrderErrors(fn () => app(OrderWriter::class)->save($c, mkOrderData($lot->id, [
        'number' => '', 'ordered_on' => '', 'places' => -1, 'hours' => 'x', 'amount' => '-3', 'starts_on' => '2027-03-01', 'ends_on' => '2027-02-01',
    ]), admin()));

    expect($errors)->toBe([
        'number' => ['Indiquez le numéro du bon de commande.'],
        'ordered_on' => ['Indiquez la date du bon de commande.'],
        'places' => ['Nombre de places invalide.'],
        'hours' => ['Nombre d\'heures invalide.'],
        'amount' => ['Montant invalide.'],
        'ends_on' => ['La fin ne peut pas précéder le début.'],
    ]);
});

it('refuses a lot of another commitment', function () {
    $c = mkCommitment();
    $foreign = mkLot(mkCommitment(['reference' => 'AUTRE']));

    expect(fn () => app(OrderWriter::class)->save($c, mkOrderData($foreign->id), admin()))->toThrow(NotFoundHttpException::class);
});

it('warns when the period of the order goes beyond the commitment', function () {
    $c = mkCommitment();
    $order = app(OrderWriter::class)->save($c, mkOrderData(mkLot($c)->id, ['starts_on' => '2027-06-01', 'ends_on' => '2028-02-01']), admin());

    expect(OrderWriter::periodWarning($order, $c))->toBe('La période du bon de commande dépasse celle du marché.')
        ->and(OrderWriter::periodWarning(app(OrderWriter::class)->save($c, mkOrderData($c->lots()->first()->id, ['number' => 'BC-2', 'starts_on' => '2027-02-01', 'ends_on' => '2027-03-01']), admin()), $c))->toBeNull();
});

it('updates an order and moves it to another session', function () {
    $c = mkCommitment();
    $lot = mkLot($c);
    $order = app(OrderWriter::class)->save($c, mkOrderData($lot->id, ['session_id' => l2Session()->id]), admin());
    $next = l2Session();

    app(OrderWriter::class)->save($c, mkOrderData($lot->id, ['id' => $order->id, 'places' => 14, 'session_id' => $next->id]), admin());

    expect($order->fresh())->places->toBe(14)->training_session_id->toBe($next->id)
        ->and(CommitmentOrder::query()->count())->toBe(1);
});

it('refuses to detach a session an order targets, to delete its lot or its commitment', function () {
    $c = mkCommitment();
    $lot = mkLot($c);
    app(CommitmentWriter::class)->saveLot($c, ['number' => '2', 'title' => 'Lot 2'], admin());
    $session = l2Session();
    $order = app(OrderWriter::class)->save($c, mkOrderData($lot->id, ['session_id' => $session->id]), admin());

    expect(fn () => app(SessionLinks::class)->detach($session->id, admin()))->toThrow(UserFacingHttpException::class, 'Un bon de commande vise cette session.')
        ->and(fn () => app(CommitmentWriter::class)->deleteLot($lot, admin()))->toThrow(UserFacingHttpException::class, 'Ce lot a des sessions, des financements ou des bons de commande rattachés.');

    app(OrderWriter::class)->delete($order, admin());
    app(SessionLinks::class)->detach($session->id, admin());
    $withOrder = mkCommitment(['reference' => 'AUTRE']);
    app(OrderWriter::class)->save($withOrder, mkOrderData(mkLot($withOrder)->id), admin());

    expect($order->fresh()->trashed())->toBeTrue()
        ->and(fn () => app(CommitmentWriter::class)->delete($withOrder, admin()))->toThrow(UserFacingHttpException::class, 'Cet engagement a des sessions, des financements ou des bons de commande rattachés : détachez-les d\'abord.');
});

it('answers 403 when the commitment is outside the manage scope', function () {
    $c = mkCommitment();
    $lot = mkLot($c);
    $user = l2User([Permissions::VIEW => null, Permissions::MANAGE => AccessScope::Own]);
    $c->forceFill(['responsible_user_id' => $user->id])->save();
    $this->actingAs($user);
    $this->post("/marches/{$c->id}/orders", mkOrderData($lot->id))->assertRedirect();
    expect(CommitmentOrder::query()->count())->toBe(1);

    $other = mkCommitment(['reference' => 'AUTRE', 'das_id' => null]);
    $otherLot = mkLot($other);
    $viewer = l2User([Permissions::VIEW => AccessScope::Own, Permissions::MANAGE => AccessScope::Own]);
    $this->actingAs($viewer)->post("/marches/{$c->id}/orders", mkOrderData($lot->id, ['number' => 'X']))->assertNotFound();
    $this->actingAs(l2User([Permissions::VIEW => AccessScope::All, Permissions::MANAGE => AccessScope::Own]))
        ->post("/marches/{$other->id}/orders", mkOrderData($otherLot->id))->assertForbidden();
});

it('gives the order dialog what it prefills: unit of the lot, capacity, hours and dates of its sessions, what remains of the maximum', function () {
    $c = mkCommitment(['max_amount' => '50 000,00']);
    $lot = mkLot($c, 10, [l2Training()->id]);
    $session = l2Session(null, ['planned_hours' => '35', 'capacity' => 12]);
    app(SessionLinks::class)->attach($lot, $session->id, admin());
    app(OrderWriter::class)->save($c, mkOrderData($lot->id), admin());
    $this->actingAs(admin(twoFactor: true));

    $this->get("/marches/{$c->id}")->assertOk()->assertInertia(fn ($p) => $p
        ->where('commitment.max_amount_cents', 5000000)
        ->where('commitment.ordered_amount_cents', 630000)
        ->where('lots.0.unit', 'hour')
        ->where('lots.0.sessions.0.capacity', 12)
        ->where('lots.0.sessions.0.planned_hours', '35.00')
        ->where('lots.0.sessions.0.starts_on', '2026-12-07'));

    $hit = $this->getJson("/marches/{$c->id}/lots/{$lot->id}/sessions/search?q=")->assertOk()->json('0');
    expect($hit)->toMatchArray(['capacity' => 12, 'planned_hours' => '35.00']);
});
