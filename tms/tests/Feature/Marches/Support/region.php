<?php

/*
 * Helpers of the Région export tests (Marchés M6b), included with require_once.
 */

use App\Modules\Core\Access\AccessScope;
use App\Modules\Core\Access\Scopes;
use App\Modules\Core\References\ReferenceItem;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Core\References\RegionReferenceSeeder;
use App\Modules\Core\Users\User;
use App\Modules\Crm\People\Person;
use App\Modules\Marches\Commitments\CommitmentLot;
use App\Modules\Marches\Commitments\CommitmentSessionLink;
use App\Modules\Marches\Commitments\CommitmentWriter;
use App\Modules\Marches\Commitments\PublicCommitment;
use App\Modules\Marches\Links\FundingLinks;
use App\Modules\Marches\Region\RegionEntryForm;
use App\Modules\Sessions\Enrolments\Enrolment;
use App\Modules\Sessions\Enrolments\Enrolments;
use App\Modules\Sessions\Sessions\TrainingSession;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

require_once __DIR__.'/marches.php';

/** Communes of the tests, written by the owner (the runtime role only reads them). */
const RG_COMMUNES = [
    ['44000', '44109', 'NANTES'],
    ['83400', '83069', 'HYERES'],
    ['83400', '83069', 'GIENS'],
    ['73000', '73065', 'CHAMBERY'],
    ['73000', '73008', 'BARBERAZ'],
];

function rgSetUp(): void
{
    mkSetUp();
    RegionReferenceSeeder::run();
    DB::connection('pgsql_owner')->table('insee_communes')->delete();
    DB::connection('pgsql_owner')->table('insee_communes')->insert(array_map(
        fn (array $c) => ['postal_code' => $c[0], 'insee_code' => $c[1], 'name' => $c[2]], RG_COMMUNES,
    ));
}

function rgTearDown(): void
{
    DB::connection('pgsql_owner')->table('insee_communes')->delete();
}

/** The Région value of $list whose key is $key. */
function rgItem(ReferenceList $list, string $key): ReferenceItem
{
    return ReferenceItem::query()->where('list', $list->value)->where('code', 'r'.$key)->firstOrFail();
}

function rgPerson(string $last, array $attributes = []): Person
{
    return Person::query()->create(['last_name' => $last, 'first_name' => 'Léa', 'is_individual' => true, ...$attributes]);
}

/**
 * A Région commitment (region_export unless overridden), its lot, a session
 * and $people enrolled in one dossier funded by the buyer and linked to the lot.
 *
 * @param  list<Person>  $people
 * @return array{0: PublicCommitment, 1: CommitmentLot, 2: TrainingSession, 3: list<Enrolment>}
 */
function rgFunded(array $people, array $commitment = [], array $lot = []): array
{
    $c = mkCommitment(['region_export' => true, 'reference' => 'RG-'.uniqid(), ...$commitment]);
    $l = mkLot($c, 12);
    if ($lot !== []) {
        $l = app(CommitmentWriter::class)->saveLot($c, [
            'id' => $l->id, 'number' => '1', 'title' => 'Lot unique', 'places' => 12, 'unit_price' => '15,00',
            'pricing_unit_id' => crmItem(ReferenceList::PricingUnit, 'Heure stagiaire')->id, 'hours' => null, 'training_ids' => [], ...$lot,
        ], admin());
    }
    [$session] = cnSession();
    $dossier = l2Dossier();
    $enrolments = array_map(fn (Person $p) => l2Enrol($dossier, $session, $p), $people);
    app(FundingLinks::class)->attach($l, l2Funding($dossier, ['funder_organisation_id' => $c->buyer_organisation_id])->id, admin());

    return [$c, $l, $session, $enrolments];
}

function rgState(Enrolment $e, string $status): void
{
    if ($status === 'abandoned') {
        app(Enrolments::class)->abandon($e->fresh(), CarbonImmutable::parse('2026-09-10'), crmItem(ReferenceList::AbandonReason, 'Démission')->id);

        return;
    }
    Enrolment::query()->whereKey($e->id)->update(['status' => $status, 'waitlist_position' => $status === 'waitlisted' ? 1 : null]);
}

/** Files $session under $lot with the Région action number $number. */
function rgAction(CommitmentLot $lot, TrainingSession $session, ?string $number = 'AC-2027-001'): void
{
    CommitmentSessionLink::query()->updateOrCreate(
        ['training_session_id' => $session->id],
        ['lot_id' => $lot->id, 'region_action_number' => $number, 'created_by' => admin()->id],
    );
}

/** A person with every identity value of the Région import. */
function rgTrainee(string $last, array $attributes = []): Person
{
    return rgPerson($last, ['civility' => 'Mme', 'birth_date' => '1990-04-12', 'nationality' => '250', 'birth_country' => '250', 'birth_insee_code' => '44109',
        'mobile' => '+33612345678', 'email' => Str::slug($last).'@example.test', ...$attributes]);
}

/** Fills every value of $form the Région import requires. */
function rgCompleteForm(RegionEntryForm $form): RegionEntryForm
{
    $form->forceFill([
        'street_number' => '3', 'street_type_id' => rgItem(ReferenceList::RegionStreetType, '17')->id, 'street_label' => 'des Lilas',
        'postal_code' => '44000', 'city' => 'NANTES', 'insee_code' => '44109',
        'general_objective_id' => rgItem(ReferenceList::RegionGeneralObjective, '5')->id,
        'professional_situation_id' => rgItem(ReferenceList::RegionProfessionalSituation, '4')->id,
        'france_travail_registered' => true, 'are_beneficiary' => true, 'other_allowance_beneficiary' => false, 'rsa_beneficiary' => false, 'aah_beneficiary' => false,
        'boe_id' => rgItem(ReferenceList::RegionBoe, '2')->id, 'recent_school_leaver' => false,
        'school_level_id' => rgItem(ReferenceList::RegionSchoolLevel, '4')->id, 'last_class_id' => rgItem(ReferenceList::RegionLastClass, '2')->id,
        'certification_id' => rgItem(ReferenceList::RegionCertification, '53')->id, 'certification_level_id' => rgItem(ReferenceList::RegionSchoolLevel, '4')->id,
        'socio_category_id' => rgItem(ReferenceList::RegionSocioCategory, '5')->id,
        'public_category_id' => rgItem(ReferenceList::RegionPublicCategory, '1')->id,
    ])->save();

    return $form;
}

/**
 * A user holding these rights, each with its scope (null: « Tout »).
 *
 * @param  array<string, AccessScope|null>  $grants
 */
function rgUser(array $grants): User
{
    $user = userWithPermissions(array_keys($grants));
    $role = $user->roles()->firstOrFail();
    foreach ($grants as $permission => $scope) {
        if ($scope !== null) {
            DB::table(Scopes::TABLE)->insert(['tenant_id' => tenant()->id, 'role_id' => $role->id, 'permission' => $permission, 'scope' => $scope->value]);
        }
    }
    Scopes::forget();

    return $user;
}
