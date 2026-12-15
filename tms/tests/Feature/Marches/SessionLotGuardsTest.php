<?php

use App\Exceptions\UserFacingHttpException;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Finance\Invoices\Invoice;
use App\Modules\Finance\Invoices\InvoiceStatus;
use App\Modules\Marches\Billing\BillingLocks;
use App\Modules\Marches\Commitments\CommitmentWriter;
use App\Modules\Marches\Links\SessionLinks;
use App\Modules\Marches\Orders\OrderWriter;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

require_once __DIR__.'/Support/marches.php';
require_once __DIR__.'/../Finance/Support/free.php';
require_once __DIR__.'/Support/billing.php';

beforeEach(function () {
    mkSetUp();
    frGotenberg();
    $this->travelTo(CarbonImmutable::parse('2027-03-15 10:00', 'Europe/Paris'));
});

/** The validation messages raised by $fn (empty when it passes). */
function sgErrors(Closure $fn): array
{
    try {
        $fn();
    } catch (ValidationException $e) {
        return array_merge(...array_values($e->errors()));
    }

    return [];
}

it('refuses to detach a session whose flat price is invoiced, and allows it after a total credit note', function () {
    [$c, $lot] = msSessionLot();
    $a = msDue($lot);
    bqSettle($c, "lot:{$lot->id}:session:{$a->id}:session", 1, 'forfait');

    expect(fn () => app(SessionLinks::class)->detach($a->id, admin()))->toThrow(UserFacingHttpException::class, BillingLocks::SESSION_LINK_INVOICED);

    bqSettle($c, "lot:{$lot->id}:session:{$a->id}:session", -1, 'avoir');
    app(SessionLinks::class)->detach($a->id, admin());
    expect(app(SessionLinks::class)->lotsOf([$a->id]))->toBe([]);
});

it('refuses to file under a session lot a session whose dossier Finance already invoiced', function () {
    [$c, $lot] = msSessionLot();
    [$session] = bqSession(['2027-01-12']);
    $dossier = l2Dossier();
    l2Enrol($dossier, $session, cnPerson('Léa'));
    $invoice = frDraft(frRegion(), [['Formation', 200000, null]], ['origin' => Invoice::ORIGIN_DOSSIER, 'dossier_id' => $dossier->id]);
    $invoice->forceFill(['status' => InvoiceStatus::Validated, 'number' => 'F-2027-00042', 'issued_on' => '2027-02-01'])->save();

    expect(sgErrors(fn () => app(SessionLinks::class)->attach($lot, $session->id, admin())))->toBe([BillingLocks::DOSSIERS_INVOICED])
        ->and(sgErrors(fn () => app(OrderWriter::class)->save($c, ['lot_id' => $lot->id, 'number' => 'BC-S1', 'ordered_on' => '2027-01-05',
            'sessions' => 11, 'session_ids' => [$session->id]], admin())))->toContain(BillingLocks::DOSSIERS_INVOICED);

    // A non-session lot keeps filing it (its billing goes through the fundings).
    $other = mkLot($c, 12);
    app(SessionLinks::class)->attach($other, $session->id, admin());
    expect(app(SessionLinks::class)->lotsOf([$session->id])[$session->id]->id)->toBe($other->id);
});

it('refuses to turn into a session lot a lot whose places are invoiced', function () {
    [$c, $lot, $session] = cbSeed('Global par lot', 'Place', '450,00');
    bqSettle($c, "lot:{$lot->id}:session:{$session->id}:places", 1, 'places');

    $data = ['id' => $lot->id, 'number' => $lot->number, 'title' => $lot->title, 'places' => 20, 'unit_price' => '450,00',
        'pricing_unit_id' => crmItem(ReferenceList::PricingUnit, 'Session (forfait)')->id, 'hours' => null, 'training_ids' => [],
        'sessions' => 22, 'cancellation_rate' => '10'];
    expect(sgErrors(fn () => app(CommitmentWriter::class)->saveLot($c, $data, admin())))->toContain(BillingLocks::PRICING_LOCKED);
});
