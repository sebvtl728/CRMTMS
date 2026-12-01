<?php

namespace App\Modules\Sessions\Demo;

use App\Modules\Catalogue\TrainingData;
use App\Modules\Catalogue\Trainings;
use App\Modules\Core\Access\RoleMatrix;
use App\Modules\Core\Access\RoleModel;
use App\Modules\Core\Companies\Company;
use App\Modules\Core\Platform\Demo\DemoContext;
use App\Modules\Sessions\Amounts;
use App\Modules\Sessions\Attendance\Attendance;
use App\Modules\Sessions\Attendance\Attendances;
use App\Modules\Sessions\Attendance\Closures;
use App\Modules\Sessions\Attendance\Months;
use App\Modules\Sessions\Attendance\Signing\AttendanceSigning;
use App\Modules\Sessions\Attendance\Signing\OnsiteCatchUp;
use App\Modules\Sessions\Attendance\Signing\SignSlot;
use App\Modules\Sessions\Dossiers\Dossier;
use App\Modules\Sessions\Dossiers\DossierFromQuote;
use App\Modules\Sessions\Dossiers\DossierLine;
use App\Modules\Sessions\Dossiers\DossierWriter;
use App\Modules\Sessions\Enrolments\Enrolment;
use App\Modules\Sessions\Enrolments\Enrolments;
use App\Modules\Sessions\Modules\DatingMode;
use App\Modules\Sessions\Modules\SessionModule;
use App\Modules\Sessions\Modules\SessionModules;
use App\Modules\Sessions\Permissions;
use App\Modules\Sessions\Planning\PlacementPeriods;
use App\Modules\Sessions\Planning\Seance;
use App\Modules\Sessions\Planning\Seances;
use App\Modules\Sessions\Sessions\SessionStatus;
use App\Modules\Sessions\Sessions\SessionWriter;
use App\Modules\Sessions\Sessions\TrainingSession;
use App\Modules\Sessions\Trainers\Trainers;
use Carbon\CarbonImmutable;

/**
 * The `sessions` contributor of the demo data (after `catalogue` and `crm`):
 *
 *  - an inter session of the first training, confirmed, one day of séances
 *    last month (attendance entered by the demo formateur, the month closed)
 *    and one next week; two interlocuteurs of the first entreprise enrolled
 *    on a dossier of their own;
 *  - an intra session of the same training for the entreprise of the
 *    accepted quote, confirmed, two days in a fortnight, and the dossier made
 *    from that quote (DossierFromQuote) with its interlocuteur enrolled.
 *    Without an accepted quote (no PDF engine), that dossier is made by hand
 *    and a note says so.
 *
 * A third session, inter, of the second training (centre booklet), starts
 * today with two trainees of the second entreprise: its morning signing
 * open, one entering next week, a placement period hosted by another
 * entreprise. The past morning of the inter session is ready for an
 * on-site catch-up.
 *
 * Every séance has the demo formateur as trainer. Grants the custom role
 * « Consulter les sessions ». Gives `sessions.session_ids` (inter, intra),
 * `sessions.dossier_ids` (the dossier of the accepted quote or its hand-made
 * stand-in first, then the inter one), `sessions.enrolment_ids`.
 */
final class SessionsDemo
{
    /** Index (in crm.organisation_ids / crm.opportunity_ids) of the opportunity whose quote is accepted. */
    private const ACCEPTED = 4;

    /** Index (in crm.person_ids) of the interlocuteur of that opportunity. */
    private const ACCEPTED_CONTACT = 7;

    public static function seed(DemoContext $context): void
    {
        app(RoleMatrix::class)->set(RoleModel::query()->findOrFail($context->get('core.custom_role_id')), Permissions::SESSIONS_VIEW, true);

        /** @var list<string> $trainingIds */
        $trainingIds = $context->has('catalogue.training_ids') ? $context->get('catalogue.training_ids') : [];
        /** @var list<string> $organisations */
        $organisations = $context->has('crm.organisation_ids') ? $context->get('crm.organisation_ids') : [];
        /** @var list<string> $people */
        $people = $context->has('crm.person_ids') ? $context->get('crm.person_ids') : [];
        $training = $trainingIds === [] ? null : app(Trainings::class)->find($trainingIds[0]);
        if ($training === null || count($organisations) <= self::ACCEPTED || count($people) <= self::ACCEPTED_CONTACT) {
            $context->note('Sessions : formations ou fiches du CRM absentes, sessions non créées.');

            return;
        }
        $trainer = Trainers::forUser($context->user('formateur')) ?? Trainers::ensureForUser($context->user('formateur'));
        if ($trainer === null) {
            $context->note('Sessions : formateur de démonstration introuvable, séances sans formateur.');
        }

        $context->as('admin', function () use ($context, $training, $trainingIds, $organisations, $people, $trainer): void {
            $today = CarbonImmutable::now(config('app.timezone'))->startOfDay();
            $lastMonth = $today->subMonthNoOverflow()->startOfMonth();
            $past = $lastMonth->addDays(14)->startOfWeek();
            $next = $today->addWeek()->startOfWeek();
            $later = $today->addWeeks(2)->startOfWeek();

            // The inter session: a day last month, a day next week.
            $inter = self::session($training, ['kind' => 'inter', 'capacity' => 10, 'location_kind' => 'address',
                'location_text' => '12 rue des Formations, 69003 Lyon', 'starts_on' => $past->toDateString(), 'ends_on' => $next->toDateString()]);
            $interSeances = self::seances($inter, [$past, $next], $trainer?->id);
            $interDossier = self::dossier($training, $organisations[0], 2);
            $line = $interDossier->lines()->firstOrFail();
            $enrolments = app(Enrolments::class);
            $trainees = [
                $enrolments->enrol($interDossier, $line, $inter, $people[0]),
                $enrolments->enrol($interDossier, $line, $inter, $people[1]),
            ];

            // The intra session of the entreprise of the accepted quote, and its dossier.
            $intra = self::session($training, ['kind' => 'intra', 'organisation_id' => $organisations[self::ACCEPTED], 'location_kind' => 'client',
                'starts_on' => $later->toDateString(), 'ends_on' => $later->addDay()->toDateString()]);
            self::seances($intra, [$later, $later->addDay()], $trainer?->id);
            $quoteId = $context->has('crm.accepted_quote_id') ? $context->get('crm.accepted_quote_id') : null;
            if (is_string($quoteId)) {
                $quoteDossier = app(DossierFromQuote::class)->create($quoteId, ['lines' => [0 => [
                    'session_id' => $intra->id, 'pricing_mode' => DossierLine::PER_TRAINEE, 'trainees' => [$people[self::ACCEPTED_CONTACT]],
                ]]], $context->user('admin'));
            } else {
                $context->note('Sessions : aucun devis accepté, dossier de l\'entreprise de la session intra créé à la main.');
                $quoteDossier = self::dossier($training, $organisations[self::ACCEPTED], 1);
                $enrolments->enrol($quoteDossier, $quoteDossier->lines()->firstOrFail(), $intra, $people[self::ACCEPTED_CONTACT]);
            }

            // The past morning of the inter session ready for an on-site catch-up (before its month is closed).
            app(OnsiteCatchUp::class)->prepare($inter, $past->toDateString(), SignSlot::MORNING, $context->user('admin'));

            $second = count($trainingIds) > 1 ? app(Trainings::class)->find($trainingIds[1]) : null;
            if ($second !== null && count($organisations) > 6 && count($people) > 9) {
                self::sessionOfTheDay($context, $second, $organisations, $people, $trainer?->id, $today);
            }

            // Last month's attendance, entered by the formateur (one late arrival), then the month closed.
            $context->as('formateur', function () use ($interSeances, $past, $trainees): void {
                $attendances = app(Attendances::class);
                foreach ($interSeances as $seance) {
                    if ($seance->date->isSameDay($past) && $seance->start() === '13:30') {
                        $attendances->record($seance, $trainees[1]->id, Attendance::PARTIAL, 150, 'Arrivée en retard (rendez-vous médical).');
                    }
                    if ($seance->date->isSameDay($past)) {
                        $attendances->allPresent($seance);
                    }
                }
            });
            app(Closures::class)->close($inter, Months::key($lastMonth));

            $context->set('sessions.session_ids', [$inter->id, $intra->id]);
            $context->set('sessions.dossier_ids', [$quoteDossier->id, $interDossier->id]);
            $context->set('sessions.enrolment_ids', Enrolment::query()->whereIn('dossier_id', [$quoteDossier->id, $interDossier->id])->orderBy('created_at')->pluck('id')->all());
        });
    }

    /**
     * An inter session of the second training (centre booklet) from today,
     * two trainees of the second entreprise: its morning signing open, one
     * entering next week, a placement period hosted by another entreprise.
     *
     * @param  list<string>  $organisations
     * @param  list<string>  $people
     */
    private static function sessionOfTheDay(DemoContext $context, TrainingData $training, array $organisations, array $people, ?string $trainerId, CarbonImmutable $today): void
    {
        $next = $today->addWeek();
        $session = self::session($training, ['kind' => 'inter', 'capacity' => 8, 'location_kind' => 'address', 'location_text' => '12 rue des Formations, 69003 Lyon',
            'starts_on' => $today->toDateString(), 'ends_on' => $today->addWeeks(3)->toDateString()]);
        self::seances($session, [$today, $next], $trainerId);
        $dossier = self::dossier($training, $organisations[1], 2);
        $line = $dossier->lines()->firstOrFail();
        $enrolments = app(Enrolments::class);
        $present = $enrolments->enrol($dossier, $line, $session, $people[2]);
        $enrolments->enrol($dossier, $line, $session, $people[3], ['entered_on' => $next->toDateString()]);

        $period = PlacementPeriods::save($session, ['label' => 'Stage en entreprise', 'starts_on' => $today->addWeeks(2)->toDateString(), 'ends_on' => $today->addWeeks(3)->toDateString()]);
        PlacementPeriods::setHost($period, $present, ['organisation_id' => $organisations[6], 'tutor_person_id' => $people[9]]);

        app(AttendanceSigning::class)->open($session, $today->toDateString(), SignSlot::MORNING, $context->user('admin'));
    }

    /**
     * A confirmed session of $training, its module dated in séances.
     *
     * @param  array<string, mixed>  $data
     */
    private static function session(TrainingData $training, array $data): TrainingSession
    {
        $session = app(SessionWriter::class)->create([
            'training_id' => $training->id, 'organisation_id' => null, 'capacity' => null, 'location_text' => null,
            'planned_hours' => '', 'responsible_user_id' => null, 'status' => SessionStatus::Confirmed->value, 'notes' => null, ...$data,
        ]);
        foreach (SessionModule::query()->where('training_session_id', $session->id)->get() as $module) {
            app(SessionModules::class)->switchMode($module, DatingMode::Seances->value);
        }

        return $session;
    }

    /**
     * A morning and an afternoon séance on each day, on the first module.
     *
     * @param  list<CarbonImmutable>  $days
     * @return list<Seance>
     */
    private static function seances(TrainingSession $session, array $days, ?string $trainerId): array
    {
        $module = SessionModule::query()->where('training_session_id', $session->id)->orderBy('position')->firstOrFail();
        $seances = [];
        foreach ($days as $day) {
            foreach ([['09:00', '12:30'], ['13:30', '17:00']] as [$start, $end]) {
                $seances[] = app(Seances::class)->create($session, [
                    'session_module_id' => $module->id, 'date' => $day->toDateString(), 'starts_at' => $start, 'ends_at' => $end, 'trainer_id' => $trainerId,
                ]);
            }
        }

        return $seances;
    }

    /** A dossier of $organisation for $count trainees of $training, priced per trainee. */
    private static function dossier(TrainingData $training, string $organisationId, int $count): Dossier
    {
        return app(DossierWriter::class)->create([
            'company_id' => Company::query()->where('is_default', true)->firstOrFail()->id,
            'account_organisation_id' => $organisationId, 'account_person_id' => null, 'das_id' => $training->das_id,
            'lines' => [[
                'kind' => DossierLine::TRAINING, 'training_id' => $training->id, 'label' => $training->title, 'quantity' => (string) $count,
                'unit' => 'stagiaire', 'unit_price' => Amounts::decimal($training->price_company_cents ?? 0), 'discount_percent' => '',
                'pricing_mode' => DossierLine::PER_TRAINEE,
            ]],
        ]);
    }
}
