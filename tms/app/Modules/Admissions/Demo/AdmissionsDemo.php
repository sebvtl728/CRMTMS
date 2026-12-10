<?php

namespace App\Modules\Admissions\Demo;

use App\Modules\Admissions\Alternance\AlternanceWriter;
use App\Modules\Admissions\Alternance\ContractType;
use App\Modules\Admissions\Candidatures\Candidature;
use App\Modules\Admissions\Candidatures\CandidatureStatus;
use App\Modules\Admissions\Candidatures\CandidatureTransitions;
use App\Modules\Admissions\Candidatures\CandidatureWriter;
use App\Modules\Admissions\InfoMeetings\EntryForm;
use App\Modules\Admissions\InfoMeetings\InfoMeetingEntries;
use App\Modules\Admissions\InfoMeetings\InfoMeetingEntry;
use App\Modules\Admissions\InfoMeetings\InfoMeetingWriter;
use App\Modules\Admissions\OnlineTests\OnlineAttempts;
use App\Modules\Admissions\OnlineTests\OnlineTests;
use App\Modules\Admissions\Positioning\PositioningSendings;
use App\Modules\Catalogue\TrainingData;
use App\Modules\Catalogue\Trainings;
use App\Modules\Core\Platform\Demo\DemoContext;
use App\Modules\Core\References\ReferenceItem;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Core\Users\User;
use App\Modules\Crm\Public\Trainees;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * The `admissions` contributor of the demo data (after `catalogue` and
 * `crm`): three fictitious candidates (CRM people without employer) and
 * their candidatures: one identified, one with its positioning test sent,
 * one admitted on the alternance pathway with an apprenticeship contract at
 * a demo entreprise (its interlocuteur as tutor). The second one answered
 * a published online test (a written answer left to mark). Gives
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

    /**
     * A published online test offered for $trainingIds, and the answers of
     * $candidature through a link: one choice question graded at once, one
     * written answer left to mark by hand.
     *
     * @param  list<string>  $trainingIds
     */
    private static function onlineTest(Candidature $candidature, array $trainingIds, User $admin): void
    {
        $test = app(OnlineTests::class)->create([
            'title' => 'Test de positionnement en management', 'time_limit_minutes' => 30, 'training_ids' => $trainingIds,
            'content' => ['sections' => [[
                'title' => 'Votre expérience',
                'intro' => 'Répondez sans documentation : il n\'y a pas de piège.',
                'questions' => [
                    ['id' => 'equipe', 'type' => 'single_choice', 'label' => 'Combien de personnes encadrez-vous aujourd\'hui ?', 'points' => 0,
                        'choices' => [['id' => 'aucune', 'label' => 'Aucune'], ['id' => 'moins-5', 'label' => 'Moins de 5'], ['id' => 'plus-5', 'label' => '5 ou plus']]],
                    ['id' => 'entretien', 'type' => 'single_choice', 'label' => 'Quel entretien fait le point sur l\'année écoulée et fixe les objectifs ?', 'points' => 5,
                        'choices' => [['id' => 'annuel', 'label' => 'L\'entretien annuel'], ['id' => 'embauche', 'label' => 'L\'entretien d\'embauche']], 'answer' => 'annuel'],
                    ['id' => 'situation', 'type' => 'long_text', 'label' => 'Décrivez une situation difficile avec un membre de votre équipe et ce que vous avez fait.', 'points' => 15],
                ],
            ]]],
        ], $admin);
        app(OnlineTests::class)->publish($test, $admin);

        $sending = app(PositioningSendings::class)->link($candidature, ['online_test_id' => $test->id, 'version_ids' => []], $admin);
        $attempts = app(OnlineAttempts::class);
        $attempts->start($sending);
        $attempts->save($sending, ['equipe' => 'moins-5', 'entretien' => 'annuel',
            'situation' => 'Un serveur arrivait souvent en retard : je l\'ai reçu seul, nous avons revu ses horaires et fait un point chaque semaine.']);
        $attempts->submit($sending);
    }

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
            $writer->update($candidatures[1], ['pathway' => 'trainee', 'positioning_sent_on' => $today->subDays(3)->toDateString()], $admin);
            $transitions->move($candidatures[1], CandidatureStatus::PositioningSent, $admin);
            self::onlineTest($candidatures[1], [$trainingIds[2], $trainingIds[3]], $admin);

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

            self::infoMeeting($context, $trainings, $today);

            $context->set('admissions.candidature_ids', array_map(fn (Candidature $c) => $c->id, $candidatures));
            $context->set('admissions.alternance_candidature_id', $alternance->id);
        });
    }

    /**
     * An information meeting of today on the DAS of the first training, with
     * one record « à vérifier » typed on the public form.
     *
     * @param  array<string, TrainingData>  $trainings
     */
    private static function infoMeeting(DemoContext $context, array $trainings, CarbonImmutable $today): void
    {
        $first = array_values($trainings)[0];
        $ids = array_values(array_map(fn (TrainingData $t) => $t->id, array_filter($trainings, fn (TrainingData $t) => $t->das_id === $first->das_id && $t->is_active)));
        $meeting = app(InfoMeetingWriter::class)->create([
            'title' => 'Info collective '.$first->das_label,
            'starts_at' => $today->format('Y-m-d').' 14:00',
            'ends_at' => $today->format('Y-m-d').' 16:00',
            'location' => 'Salle 1',
            'das_id' => $first->das_id,
            'responsible_user_id' => $context->user('charge')->id,
            'training_ids' => array_slice($ids, 0, 3),
        ], $context->user('admin'));
        $clean = EntryForm::validate($meeting, [
            'first_name' => 'Inès', 'last_name' => 'Benali', 'birth_date' => '2002-05-14', 'mobile' => '0612345678',
            'email' => 'ines.benali@exemple-candidat.test', 'postal_code' => '69003', 'city' => 'Lyon',
            'professional_situation_id' => ReferenceItem::options(ReferenceList::ProfessionalSituation)->first()?->id,
            'education_level_id' => ReferenceItem::options(ReferenceList::EducationLevel)->first()?->id,
            'training_ids' => [$ids[0]], 'consent' => true,
        ]);
        app(InfoMeetingEntries::class)->submit($meeting, $clean, InfoMeetingEntry::PUBLIC, null);
    }
}
