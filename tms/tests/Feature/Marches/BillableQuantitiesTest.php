<?php

use App\Modules\Core\References\ReferenceList;
use App\Modules\Finance\Invoices\Invoice;
use App\Modules\Finance\Invoices\InvoiceStatus;
use App\Modules\Finance\Public\CommitmentInvoices;
use App\Modules\Marches\Billing\BillableQuantities;
use App\Modules\Marches\Commitments\CommitmentLot;
use App\Modules\Marches\Commitments\CommitmentWriter;
use App\Modules\Marches\Commitments\PublicCommitment;
use App\Modules\Marches\Links\FundingLinks;
use App\Modules\Sessions\Attendance\Attendances;
use App\Modules\Sessions\Attendance\Closures;
use App\Modules\Sessions\Sessions\TrainingSession;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/Support/marches.php';
require_once __DIR__.'/../Finance/Support/free.php';

beforeEach(function () {
    mkSetUp();
    $this->travelTo(CarbonImmutable::parse('2027-03-15 10:00', 'Europe/Paris'));
});

/** A January–March 2027 session, one 3 h séance on each given day. */
function bqSession(array $days): array
{
    $session = plSession('2027-01-01', '2027-03-31');
    $module = plModule($session);

    return [$session, array_map(fn (string $d) => plSeance($module, $d, '09:00', '12:00'), $days)];
}

/** Enrols $names in one dossier funded by the buyer (status $status) linked to $lot. */
function bqFunded(PublicCommitment $c, CommitmentLot $lot, TrainingSession $session, array $names, string $status = 'agreed'): array
{
    $dossier = l2Dossier();
    $enrolments = array_map(fn (string $n) => l2Enrol($dossier, $session, cnPerson($n)), $names);
    $extra = $status === 'agreed' ? ['agreed_on' => '2026-12-01', 'agreement_number' => 'R-1'] : [];
    app(FundingLinks::class)->attach($lot, l2Funding($dossier, ['funder_organisation_id' => $c->buyer_organisation_id, 'status' => $status, ...$extra])->id, admin());

    return $enrolments;
}

function bqClose(TrainingSession $session, string ...$months): void
{
    foreach ($months as $month) {
        app(Closures::class)->close($session->refresh(), $month);
    }
}

/** A validated commitment invoice settling $quantity on $key. */
function bqSettle(PublicCommitment $c, string $key, int $quantity, string $draftKey): void
{
    $draft = app(CommitmentInvoices::class)->draft(admin(), [
        'commitment_id' => $c->id, 'company_id' => frCompany()->id, 'recipient_id' => $c->buyer_organisation_id, 'draft_key' => $draftKey,
    ], [['label' => 'Heures', 'quantity' => '1', 'unit' => 'heure', 'unit_price_cents' => 100, 'match_key' => $key, 'match_quantity' => $quantity]]);
    Invoice::query()->whereKey($draft['id'])->firstOrFail()->forceFill(['status' => InvoiceStatus::Validated, 'number' => 'F-2027-'.random_int(10000, 99999), 'issued_on' => '2027-03-01'])->save();
}

/** @return array<string, mixed> the row of $session in $lot */
function bqRow(array $quantities, CommitmentLot $lot, TrainingSession $session, string $unit = 'hours'): ?array
{
    return collect($quantities['lots'][$lot->id] ?? [])->firstWhere('match_key', "lot:{$lot->id}:session:{$session->id}:{$unit}");
}

it('bills the closed months up to a month, then only what was not settled yet', function () {
    $c = mkCommitment();
    $lot = mkLot($c, 20);
    [$session, $seances] = bqSession(['2027-01-12', '2027-02-09']);
    [$lea] = bqFunded($c, $lot, $session, ['Léa']);
    cnPresent($seances, $lea);
    bqClose($session, '2027-01', '2027-02');

    $january = bqRow(BillableQuantities::forCommitment($c, '2027-01'), $lot, $session);
    expect($january['due_quantity'])->toBe(180)->and($january['trainees'])->toBe([['enrolment_id' => $lea->id, 'minutes' => 180]]);

    bqSettle($c, $january['match_key'], 180, 'jan');
    $row = bqRow(BillableQuantities::forCommitment($c, '2027-02'), $lot, $session);
    expect($row['due_quantity'])->toBe(180)->and($row['settled'])->toBe(180);
});

it('carries an hour corrected after an invoice to the next one, negative when it went down', function () {
    $c = mkCommitment();
    $lot = mkLot($c, 20);
    [$session, $seances] = bqSession(['2027-01-12', '2027-01-13']);
    [$lea] = bqFunded($c, $lot, $session, ['Léa']);
    cnPresent($seances, $lea);
    bqClose($session, '2027-01');
    $key = bqRow(BillableQuantities::forCommitment($c, '2027-01'), $lot, $session)['match_key'];
    bqSettle($c, $key, 360, 'jan');

    app(Closures::class)->reopen($session->refresh(), '2027-01', 'Erreur');
    app(Attendances::class)->record($seances[1], $lea->id, 'absent', null, null);
    bqClose($session, '2027-01');

    expect(bqRow(BillableQuantities::forCommitment($c, '2027-01'), $lot, $session)['due_quantity'])->toBe(-180);
});

it('never proposes again a quantity lowered by hand: the computed quantity is settled', function () {
    $c = mkCommitment();
    $lot = mkLot($c, 20);
    [$session, $seances] = bqSession(['2027-01-12']);
    [$lea] = bqFunded($c, $lot, $session, ['Léa']);
    cnPresent($seances, $lea);
    bqClose($session, '2027-01');
    // Invoiced 1 « heure » by hand, settling the 180 computed minutes.
    bqSettle($c, "lot:{$lot->id}:session:{$session->id}:hours", 180, 'jan');

    expect(bqRow(BillableQuantities::forCommitment($c, '2027-01'), $lot, $session)['due_quantity'])->toBe(0);
});

it('leaves out a funding not agreed and an open month, with a warning', function () {
    $c = mkCommitment();
    $lot = mkLot($c, 20);
    [$session, $seances] = bqSession(['2027-01-12', '2027-02-09']);
    [$lea] = bqFunded($c, $lot, $session, ['Léa']);
    [$tom] = bqFunded($c, $lot, $session, ['Tom'], 'requested');
    cnPresent($seances, $lea);
    cnPresent($seances, $tom);
    bqClose($session, '2027-01');

    $q = BillableQuantities::forCommitment($c, '2027-02');
    expect(bqRow($q, $lot, $session)['due_quantity'])->toBe(180)
        ->and($q['warnings'])->toContain('1 stagiaire non facturé : financement en attente.')
        ->and(collect($q['warnings'])->contains(fn (string $w) => str_starts_with($w, 'Mois non clôturé')))->toBeTrue();
});

it('warns about a lot without unit price, never failing', function () {
    $c = mkCommitment();
    $lot = mkLot($c, 20);
    $lot->forceFill(['unit_price' => null])->save();
    [$session, $seances] = bqSession(['2027-01-12']);
    [$lea] = bqFunded($c, $lot, $session, ['Léa']);
    cnPresent($seances, $lea);
    bqClose($session, '2027-01');

    $q = BillableQuantities::forCommitment($c, '2027-01');
    expect($q['lots'])->toBe([])->and($q['warnings'])->toContain('Lot 1 sans prix unitaire : non facturé.');
});

it('owes a place from the first realised hour, keeps an abandon and skips who never came', function () {
    $c = mkCommitment();
    $lot = mkLot($c, 20);
    $lot->forceFill(['pricing_unit_id' => crmItem(ReferenceList::PricingUnit, 'Place')->id])->save();
    [$session, $seances] = bqSession(['2027-01-12']);
    [$lea, $tom, $zoe] = bqFunded($c, $lot, $session, ['Léa', 'Tom', 'Zoé']);
    cnPresent($seances, $lea);
    cnPresent($seances, $tom);
    DB::table('enrolments')->where('id', $tom->id)->update(['status' => 'abandoned', 'left_on' => '2027-01-20', 'abandon_reason_id' => crmItem(ReferenceList::AbandonReason, 'Démission')->id]);

    $row = bqRow(BillableQuantities::forCommitment($c, null), $lot, $session, 'places');
    expect($row['unit'])->toBe('place')->and($row['due_quantity'])->toBe(2);
});

it('counts a flat lot once, from the first entry', function () {
    $c = mkCommitment();
    $lot = mkLot($c, 20);
    $lot->forceFill(['pricing_unit_id' => crmItem(ReferenceList::PricingUnit, 'Forfait')->id])->save();
    [$session, $seances] = bqSession(['2027-01-12']);
    [$lea, $tom] = bqFunded($c, $lot, $session, ['Léa', 'Tom']);
    cnPresent($seances, $lea);
    cnPresent($seances, $tom);

    $rows = BillableQuantities::forCommitment($c, null)['lots'][$lot->id];
    expect($rows)->toHaveCount(1)->and($rows[0]['match_key'])->toBe("lot:{$lot->id}:flat")->and($rows[0]['due_quantity'])->toBe(1);
});

it('reads a fixed number of queries whatever the number of lots and sessions', function () {
    $count = function (int $lots, int $sessions): int {
        $c = mkCommitment(['reference' => 'R-'.uniqid()]);
        for ($l = 0; $l < $lots; $l++) {
            $lot = $l === 0 ? mkLot($c, 20) : app(CommitmentWriter::class)->saveLot($c, ['number' => (string) ($l + 1), 'title' => 'Lot', 'places' => 20, 'unit_price' => '15,00',
                'pricing_unit_id' => crmItem(ReferenceList::PricingUnit, 'Heure stagiaire')->id, 'hours' => null, 'training_ids' => []], admin());
            for ($s = 0; $s < $sessions; $s++) {
                [$session, $seances] = bqSession(['2027-01-12']);
                [$e] = bqFunded($c, $lot, $session, ['P'.$l.$s]);
                cnPresent($seances, $e);
                bqClose($session, '2027-01');
            }
        }
        DB::flushQueryLog();
        DB::enableQueryLog();
        BillableQuantities::forCommitment($c->fresh(), '2027-01');
        $n = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $n;
    };

    expect($count(3, 4))->toBe($count(1, 1));
});
