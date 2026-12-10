<?php

/*
 * Helpers shared by the tests of the Marches module, included with
 * require_once: Pest loads only the *Test.php files.
 */

use App\Modules\Core\References\ReferenceList;
use App\Modules\Core\Users\User;
use App\Modules\Crm\Public\Funders;
use App\Modules\Marches\Commitments\CommitmentLot;
use App\Modules\Marches\Commitments\CommitmentWriter;
use App\Modules\Marches\Commitments\PublicCommitment;
use App\Modules\Marches\MarchesServiceProvider;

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
