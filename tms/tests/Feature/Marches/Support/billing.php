<?php

/*
 * Helpers of the Marches billing tests (M4), included with require_once.
 * Needs Support/marches.php and Finance/Support/free.php.
 */

use App\Modules\Finance\Invoices\Invoice;
use App\Modules\Finance\Invoices\InvoiceStatus;
use App\Modules\Finance\Public\CommitmentInvoices;
use App\Modules\Marches\Commitments\CommitmentLot;
use App\Modules\Marches\Commitments\PublicCommitment;
use App\Modules\Marches\Links\FundingLinks;
use App\Modules\Sessions\Attendance\Closures;
use App\Modules\Sessions\Sessions\TrainingSession;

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
