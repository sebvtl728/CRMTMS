<?php

use App\Modules\Admissions\Alternance\AlternanceWriter;
use App\Modules\Admissions\Candidatures\Candidature;
use App\Modules\Admissions\Candidatures\CandidatureStatus;
use App\Modules\Admissions\Candidatures\CandidatureTransitions;
use App\Modules\Admissions\Candidatures\DossierCreation;
use App\Modules\Catalogue\Competences;
use App\Modules\Catalogue\TrainingModules;
use App\Modules\Core\Access\Role;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Core\Users\User;
use App\Modules\Crm\Organisations\Organisation;
use App\Modules\Crm\People\Person;
use App\Modules\Sessions\Booklets\FollowUpGrid;
use App\Modules\Sessions\Modules\SessionModule;
use App\Modules\Sessions\Planning\Seance;
use App\Modules\Sessions\Sessions\SessionWriter;
use App\Modules\Sessions\Trainers\Trainer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * An admitted apprentice of « Employé polyvalent en restauration » (« Livret de suivi » ticked unless
 * $followUpBooklet is false), with contract, dossier, séances and a trainer.
 */
function bookletApprentice(bool $followUpBooklet = true): Candidature
{
    $training = adTraining('Employé polyvalent en restauration');
    $training->update(['follow_up_booklet' => $followUpBooklet, 'competences' => Competences::parse("AT Préparer et dresser des entrées\nCP Réaliser la mise en place des entrées\n- Peser les produits\n")]);
    TrainingModules::sync($training, [['title' => 'Mise en place', 'duration_hours' => '50'], ['title' => 'Dressage', 'duration_hours' => '42']]);

    $session = app(SessionWriter::class)->create([
        'training_id' => $training->id, 'kind' => 'inter', 'organisation_id' => null,
        'starts_on' => '2027-01-04', 'ends_on' => '2027-03-31', 'planned_hours' => '', 'location_kind' => 'remote',
        'location_text' => null, 'capacity' => 10, 'responsible_user_id' => null, 'status' => 'planned', 'notes' => null,
    ]);
    $person = adPerson('Durand', ['is_individual' => true, 'address_line1' => '3 rue des Lilas', 'postal_code' => '44000', 'city' => 'Nantes', 'mobile' => '06 11 22 33 44']);
    $c = adCandidature([
        'person_id' => $person->id, 'training_id' => $training->id, 'target_session_id' => $session->id,
        'legal_representative' => ['last_name' => 'Durand', 'first_name' => 'Marc', 'relationship' => 'Père', 'phone' => '06 99 88 77 66', 'email' => null],
    ]);
    app(CandidatureTransitions::class)->move($c, CandidatureStatus::Interview, admin());
    $employer = Organisation::query()->create(['name' => 'Hôtel du Parc', 'city' => 'Nantes', 'phone' => '02 40 00 00 00']);
    app(AlternanceWriter::class)->save($c->fresh(), [
        'contract_type' => 'apprenticeship', 'employer_organisation_id' => $employer->id,
        'tutor_person_id' => adPerson('Martin', ['first_name' => 'Paul', 'birth_date' => null, 'email' => 'paul.martin@example.test'])->id,
        'starts_on' => '2027-01-04', 'ends_on' => '2027-03-31',
        'opco_organisation_id' => Organisation::query()->create(['name' => 'AKTO'])->id,
    ], admin());
    app(CandidatureTransitions::class)->move($c->fresh(), CandidatureStatus::Admitted, admin());
    $c = $c->fresh();
    $defaults = app(DossierCreation::class)->defaults($c);
    app(DossierCreation::class)->create($c, [...$defaults, 'funding' => [...$defaults['funding'], 'funding_type_id' => crmItem(ReferenceList::FundingType, 'OPCO')->id, 'amount' => '6000.00']], admin());
    $c->forceFill(['dispensed_module_ids' => [$training->modules()->where('title', 'Dressage')->value('id')]])->save();

    $module = SessionModule::query()->create(['training_session_id' => $session->id, 'position' => 0, 'title' => 'Pratique culinaire', 'planned_minutes' => 840, 'dating_mode' => 'seances']);
    $trainer = Trainer::query()->create(['person_id' => adPerson('Cauret', ['first_name' => 'Laurent', 'birth_date' => null])->id, 'status' => 'employee']);
    foreach (['2027-01-05', '2027-01-06', '2027-02-02'] as $day) {
        Seance::query()->create(['training_session_id' => $session->id, 'session_module_id' => $module->id, 'date' => $day,
            'starts_at' => '08:30', 'ends_at' => '12:30', 'trainer_id' => $trainer->id]);
    }

    return $c->fresh();
}

/** A user of the system role « Formateur » linked to the trainer whose person is named $lastName (created when missing). */
function bookletTrainerUser(string $lastName): User
{
    $user = userWithRole(Role::Formateur); // a trainer is created for the account
    $named = Trainer::query()->whereNull('user_id')
        ->whereIn('person_id', Person::query()->where('last_name', $lastName)->select('id'))->first();
    if ($named !== null) {
        Trainer::query()->where('user_id', $user->id)->forceDelete();
        $named->update(['user_id' => $user->id]);
    }

    return $user;
}

/** The key of the only skill of the grid of bookletApprentice()'s training. */
function bookletSkillKey(): string
{
    return FollowUpGrid::skillKey('Préparer et dresser des entrées', 'Réaliser la mise en place des entrées', 'Peser les produits');
}

/**
 * A row of the apprenticeship booklet as written before the switch.
 *
 * @param  array<string, mixed>  $values
 */
function tkRow(string $table, Candidature $c, array $values): string
{
    $id = $values['id'] ?? (string) Str::uuid7();
    DB::table($table)->insert([
        'id' => $id, 'tenant_id' => $c->tenant_id, 'candidature_id' => $c->id,
        'created_at' => '2027-01-31 09:00:00', 'updated_at' => '2027-01-31 09:00:00',
        ...array_map(fn ($v) => is_array($v) ? json_encode($v) : $v, $values),
    ]);

    return $id;
}

/** @param array<string, mixed> $values */
function tkLink(Candidature $c, string $month, string $signer, array $values = []): string
{
    return tkRow('booklet_links', $c, [
        'month' => $month, 'signer' => $signer, 'person_id' => $c->person_id, 'email' => $signer.'@example.test',
        'signer_name' => $signer === 'tutor' ? 'Paul MARTIN' : 'Léa DURAND', 'token_hash' => hash('sha256', Str::random(40)),
        'expires_at' => '2027-03-10 22:59:59', 'sent_at' => '2027-02-01 07:16:00', 'email_status' => 'sent', ...$values,
    ]);
}

function tkClaim(string $kind, string $subjectId, string $occurrence): void
{
    DB::table('automation_sends')->insert(['id' => (string) Str::uuid7(), 'tenant_id' => tenant()->id, 'kind' => $kind,
        'subject_id' => $subjectId, 'occurrence' => $occurrence, 'sent_at' => '2027-02-01 07:15:00']);
}
