<?php

/*
 * Helpers of the Marches billing tests (M4), included with require_once.
 * Needs Support/marches.php and Finance/Support/free.php.
 */

use App\Modules\Core\References\ReferenceList;
use App\Modules\Finance\Invoices\Invoice;
use App\Modules\Finance\Invoices\InvoiceStatus;
use App\Modules\Finance\Invoices\InvoiceValidator;
use App\Modules\Finance\Public\CommitmentInvoices;
use App\Modules\Marches\Commitments\CommitmentLot;
use App\Modules\Marches\Commitments\CommitmentWriter;
use App\Modules\Marches\Commitments\PublicCommitment;
use App\Modules\Marches\Links\FundingLinks;
use App\Modules\Marches\Links\SessionLinks;
use App\Modules\Sessions\Attendance\Closures;
use App\Modules\Sessions\Sessions\SessionWriter;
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

/**
 * A commitment billed globally per lot (« Global par lot »), invoiced by
 * CAP FORMATION, its lot at 18,50 € per trainee hour; Léa did 37 h 30 in
 * January 2027 (three séances of 12 h 30), January closed.
 *
 * @return array{0: PublicCommitment, 1: CommitmentLot, 2: TrainingSession, 3: string}
 */
function cbSeed(string $mode = 'Global par lot', string $unit = 'Heure stagiaire', string $price = '18,50', string $reference = '2026-FOR-012'): array
{
    $c = mkCommitment(['billing_mode_id' => crmItem(ReferenceList::CommitmentBillingMode, $mode)->id, 'reference' => $reference]);
    $c->forceFill(['company_id' => frCompany()->id])->save();
    $lot = mkLot($c, 20);
    $lot->forceFill(['unit_price' => str_replace(',', '.', $price), 'pricing_unit_id' => crmItem(ReferenceList::PricingUnit, $unit)->id])->save();
    $session = plSession('2027-01-01', '2027-03-31');
    $module = plModule($session);
    $seances = array_map(fn (string $d) => plSeance($module, $d, '09:00', '21:30'), ['2027-01-12', '2027-01-13', '2027-01-14']);
    [$lea] = bqFunded($c, $lot, $session, ['Léa']);
    cnPresent($seances, $lea);
    bqClose($session, '2027-01');

    return [$c->fresh(), $lot, $session, $lea->id];
}

function cbValidate(array $draft): Invoice
{
    return app(InvoiceValidator::class)->validate(Invoice::query()->findOrFail($draft['id']), frAccountant());
}

/**
 * A commitment billed globally per lot, invoiced by CAP FORMATION, with a
 * « Session (forfait) » lot at 16 000,00 € (22 sessions, cancellation fee
 * $rate %).
 *
 * @return array{0: PublicCommitment, 1: CommitmentLot}
 */
function msSessionLot(string $mode = 'Global par lot', ?string $rate = '10', string $price = '16 000,00'): array
{
    $c = mkCommitment(['billing_mode_id' => crmItem(ReferenceList::CommitmentBillingMode, $mode)->id, 'reference' => 'MOAIJ-2027']);
    $c->forceFill(['company_id' => frCompany()->id])->save();
    $lot = $c->lots()->orderBy('position')->firstOrFail();
    $lot = app(CommitmentWriter::class)->saveLot($c, [
        'id' => $lot->id, 'number' => '1', 'title' => 'MOAIJ', 'places' => null, 'unit_price' => $price,
        'pricing_unit_id' => crmItem(ReferenceList::PricingUnit, 'Session (forfait)')->id, 'hours' => null, 'training_ids' => [],
        'sessions' => 22, 'cancellation_rate' => $rate,
    ], admin());

    return [$c->fresh(), $lot];
}

/** A session of $lot (January 2027, one 3 h séance on each given day) with $names enrolled without funding. */
function msSession(CommitmentLot $lot, array $names = ['Léa', 'Marc', 'Inès'], array $days = ['2027-01-12']): array
{
    [$session, $seances] = bqSession($days);
    app(SessionLinks::class)->attach($lot, $session->id, admin());
    $dossier = l2Dossier();
    $enrolments = array_map(fn (string $n) => l2Enrol($dossier, $session, cnPerson($n)), $names);

    return [$session, $seances, $enrolments];
}

/** Cancels $session for $reason (« Annulée par le commanditaire »: indemnity due). */
function msCancel($session, string $reason = 'Annulée par le commanditaire'): void
{
    app(SessionWriter::class)->cancel($session->refresh(), crmItem(ReferenceList::CancelReason, $reason)->id);
}

/** A due session of $lot (one trainee present in January 2027). */
function msDue(CommitmentLot $lot, string $name = 'Léa'): TrainingSession
{
    [$session, $seances, [$e]] = msSession($lot, [$name]);
    cnPresent($seances, $e);

    return $session;
}
