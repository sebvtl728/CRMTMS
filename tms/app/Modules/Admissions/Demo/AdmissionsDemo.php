<?php

namespace App\Modules\Admissions\Demo;

use App\Modules\Admissions\Alternance\AlternanceWriter;
use App\Modules\Admissions\Alternance\ContractType;
use App\Modules\Admissions\Candidatures\Candidature;
use App\Modules\Admissions\Candidatures\CandidatureStatus;
use App\Modules\Admissions\Candidatures\CandidatureTransitions;
use App\Modules\Admissions\Candidatures\CandidatureWriter;
use App\Modules\Catalogue\Trainings;
use App\Modules\Core\Platform\Demo\DemoContext;
use App\Modules\Crm\Public\Trainees;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * The `admissions` contributor of the demo data (after `catalogue` and
 * `crm`): three fictitious candidates (CRM people without employer) and
 * their candidatures: one identified, one with its positioning test sent,
 * one admitted on the alternance pathway with an apprenticeship contract at
 * a demo entreprise (its interlocuteur as tutor). Gives
 * `admissions.candidature_ids` and `admissions.alternance_candidature_id`.
 */
final class AdmissionsDemo
{
    /** @var list<array{0: string, 1: string, 2: string, 3: int}> first name, last name, birth date, training index */
    private const CANDIDATES = [
        ['Yanis', 'Benali', '2004-03-12', 2],
        ['Clara', 'Vidal', '1998-09-27', 3],
        ['Noé', 'Lemaire', '2007-06-05', 1],
    ];

    public static function seed(DemoContext $context): void
    {
        /** @var list<string> $trainingIds */
        $trainingIds = $context->has('catalogue.training_ids') ? $context->get('catalogue.training_ids') : [];
        /** @var list<string> $organisations */
        $organisations = $context->has('crm.organisation_ids') ? $context->get('crm.organisation_ids') : [];
        /** @var list<string> $people */
        $people = $context->has('crm.person_ids') ? $context->get('crm.person_ids') : [];
        if (count($trainingIds) < 4 || $organisations === [] || $people === []) {
            $context->note('Admissions : formations ou fiches du CRM absentes, candidatures non créées.');

            return;
        }

        $context->as('admin', function () use ($context, $trainingIds, $organisations, $people): void {
            $admin = $context->user('admin');
            $writer = app(CandidatureWriter::class);
            $transitions = app(CandidatureTransitions::class);
            $trainings = app(Trainings::class)->findMany($trainingIds);
            $today = CarbonImmutable::now(config('app.timezone'));

            $candidatures = [];
            foreach (self::CANDIDATES as [$first, $last, $birth, $index]) {
                $trainingId = $trainingIds[$index];
                $personId = app(Trainees::class)->create([
                    'first_name' => $first, 'last_name' => $last, 'birth_date' => $birth,
                    'email' => Str::slug($first.'.'.$last, '.').'@exemple-candidat.test',
                    'das_ids' => [$trainings[$trainingId]->das_id], 'confirm_duplicate' => true,
                ]);
                $candidatures[] = $writer->create(['person_id' => $personId, 'training_id' => $trainingId, 'responsible_user_id' => $context->user('charge')->id], $admin);
            }

            // The second one: its positioning test sent.
            $writer->update($candidatures[1], ['positioning_sent_on' => $today->subDays(3)->toDateString()], $admin);
            $transitions->move($candidatures[1], CandidatureStatus::PositioningSent, $admin);

            // The third one: test received, interview, apprenticeship contract, then admitted.
            $alternance = $writer->update($candidatures[2], [
                'positioning_sent_on' => $today->subDays(20)->toDateString(),
                'positioning_received_on' => $today->subDays(14)->toDateString(),
                'positioning_result' => '14/20',
                'interview_at' => $today->subDays(7)->setTime(10, 0)->toDateTimeString(),
                'interviewer_user_id' => $context->user('charge')->id,
            ], $admin);
            $transitions->move($alternance, CandidatureStatus::Interview, $admin);
            app(AlternanceWriter::class)->save($alternance, [
                'contract_type' => ContractType::Apprenticeship->value,
                'employer_organisation_id' => $organisations[0],
                'tutor_person_id' => $people[1],
                'starts_on' => $today->addDays(30)->toDateString(),
                'ends_on' => $today->addDays(30)->addYears(2)->subDay()->toDateString(),
            ], $admin);
            $refused = app(AlternanceWriter::class)->admitAtInterview($alternance, $admin);
            if ($refused !== null) {
                $context->note('Admissions : candidat en alternance non admis ('.$refused.').');
            }

            $context->set('admissions.candidature_ids', array_map(fn (Candidature $c) => $c->id, $candidatures));
            $context->set('admissions.alternance_candidature_id', $alternance->id);
        });
    }
}
