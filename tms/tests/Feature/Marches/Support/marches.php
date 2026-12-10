<?php

/*
 * Helpers shared by the tests of the Marches module, included with
 * require_once: Pest loads only the *Test.php files.
 */

use App\Modules\Core\References\ReferenceList;
use App\Modules\Core\Users\User;
use App\Modules\Crm\People\Person;
use App\Modules\Crm\Public\Funders;
use App\Modules\Marches\Commitments\CommitmentLot;
use App\Modules\Marches\Commitments\CommitmentWriter;
use App\Modules\Marches\Commitments\PublicCommitment;
use App\Modules\Marches\Links\FundingLinks;
use App\Modules\Marches\MarchesServiceProvider;
use App\Modules\Marches\Orders\OrderWriter;
use App\Modules\Sessions\Attendance\Attendances;
use App\Modules\Sessions\Enrolments\Enrolment;
use App\Modules\Sessions\Sessions\TrainingSession;

require_once __DIR__.'/../../Sessions/Support/lot2a.php';
require_once __DIR__.'/../../Sessions/Support/planning.php';

function mkSetUp(): void
{
    plSetUp();
    MarchesServiceProvider::registerReferenceUsage();
    MarchesServiceProvider::registerTrainingUsage();
}

/** The fiche id of a public funder named $name (created once). */
function mkBuyer(string $name = 'Région Grand Est'): string
{
    return app(Funders::class)->ensure($name, 'public')['id'];
}

/** @param array<string, mixed> $overrides */
function mkData(array $overrides = []): array
{
    return [
        'type_id' => crmItem(ReferenceList::CommitmentType, 'Marché')->id,
        'buyer_organisation_id' => mkBuyer(),
        'reference' => '2026-FOR-012',
        'title' => 'Formations qualifiantes hôtellerie 2027',
        'das_id' => crmItem(ReferenceList::Das, 'Hôtellerie-restauration')->id,
        'starts_on' => '2027-01-01',
        'ends_on' => '2027-12-31',
        'max_amount' => '120 000,00',
        'billing_mode_id' => crmItem(ReferenceList::CommitmentBillingMode, 'Global par lot')->id,
        'responsible_user_id' => null,
        'notes' => null,
        ...$overrides,
    ];
}

/** @param array<string, mixed> $overrides */
function mkCommitment(array $overrides = [], ?User $by = null): PublicCommitment
{
    return app(CommitmentWriter::class)->create(mkData($overrides), $by ?? admin());
}

/** The first lot of $commitment, given these places and trainings. */
function mkLot(PublicCommitment $commitment, ?int $places = 12, array $trainingIds = []): CommitmentLot
{
    $lot = $commitment->lots()->orderBy('position')->firstOrFail();

    return app(CommitmentWriter::class)->saveLot($commitment, [
        'id' => $lot->id, 'number' => '1', 'title' => 'Lot unique', 'places' => $places, 'unit_price' => '15,00',
        'pricing_unit_id' => crmItem(ReferenceList::PricingUnit, 'Heure stagiaire')->id, 'hours' => null, 'training_ids' => $trainingIds,
    ], admin());
}

function cnPerson(string $last): Person
{
    return Person::query()->create(['last_name' => $last, 'first_name' => 'Test', 'is_individual' => true]);
}

/** A September 2026 session with one 09:00–12:00 séance (180 min) per given day. */
function cnSession(array $days = ['2026-09-02']): array
{
    $session = plSession('2026-09-01', '2026-09-30');
    $module = plModule($session);
    $seances = array_map(fn (string $d) => plSeance($module, $d, '09:00', '12:00'), $days);

    return [$session, $seances];
}

/** Enrols $names in $session in one dossier funded by the buyer and linked to $lot. */
function cnFunded(PublicCommitment $c, CommitmentLot $lot, TrainingSession $session, array $names): array
{
    $dossier = l2Dossier();
    $enrolments = array_map(fn (string $n) => l2Enrol($dossier, $session, cnPerson($n)), $names);
    app(FundingLinks::class)->attach($lot, l2Funding($dossier, ['funder_organisation_id' => $c->buyer_organisation_id])->id, admin());

    return $enrolments;
}

function cnPresent(array $seances, Enrolment $e): void
{
    foreach ($seances as $seance) {
        app(Attendances::class)->record($seance, $e->id, 'present', null, null);
    }
}

function cnOrder(PublicCommitment $c, CommitmentLot $lot, ?TrainingSession $session, array $overrides = []): string
{
    return app(OrderWriter::class)->save($c, ['lot_id' => $lot->id, 'number' => 'BC-'.uniqid(), 'ordered_on' => '2026-08-20',
        'session_id' => $session?->id, 'places' => 10, 'hours' => '30', 'amount' => '450,00', ...$overrides], admin())->id;
}
