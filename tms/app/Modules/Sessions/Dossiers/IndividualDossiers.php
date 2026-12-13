<?php

namespace App\Modules\Sessions\Dossiers;

use App\Modules\Catalogue\Trainings;
use App\Modules\Core\Companies\Company;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Core\Users\User;
use App\Modules\Crm\Public\DuplicateTrainee;
use App\Modules\Crm\Public\Funders;
use App\Modules\Crm\Public\Trainees;
use App\Modules\Sessions\Amounts;
use App\Modules\Sessions\Enrolments\Enrolments;
use App\Modules\Sessions\Enrolments\EnrolmentStatus;
use App\Modules\Sessions\Enrolments\GroupEnrolment;
use App\Modules\Sessions\Fundings\FundingStatus;
use App\Modules\Sessions\Fundings\FundingWriter;
use App\Modules\Sessions\Permissions;
use App\Modules\Sessions\Public\FunderDefaults;
use App\Modules\Sessions\Public\FundingProposals;
use App\Modules\Sessions\Sessions\SessionListQuery;
use App\Modules\Sessions\Sessions\TrainingSession;
use App\Modules\Sessions\SessionsVisibility;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * « Inscrire des particuliers » (spec 2026-12-13 § 1): from a session, for
 * each person of a list (a person of the CRM, or one created on the spot
 * with {new_person: {first_name, last_name, email, birth_date,
 * confirm_duplicate, ref}}), in one transaction:
 *
 *  1. the person flagged « Particulier » (Crm\Public\Trainees: created so, or
 *     markIndividual), given the DAS of the training;
 *  2. her dossier (DossierWriter): contractant = her, the default company or
 *     the one given, the DAS of the training, one training line priced per
 *     trainee at the price given, the user responsible;
 *  3. her enrolment on the session (Enrolments: places, waiting list,
 *     duplicates, common entry day);
 *  4. with a funding {funder_organisation_id, funding_type_id, status}: a
 *     funding of the whole dossier at its price, « paie directement » as
 *     the funder's fiche says (default yes); with funding.proposal (the
 *     name of a module of FundingProposals, « financé par le marché »), the
 *     funder must be the one proposed, and the fundings created are handed
 *     to the module (linked to the lot) in the same transaction.
 *
 * All or nothing: the errors come back per person (trainees.<j>,
 * trainees.<j>.<field>), those of the batch on their own key (unit_price,
 * company_id, funding.<field>, training_session_id).
 */
final class IndividualDossiers
{
    public const MAX = 50;

    public const TWICE = 'Cette personne figure deux fois dans la liste.';

    private const NEW_PERSON_FIELDS = ['civility', 'first_name', 'last_name', 'email', 'phone', 'mobile', 'birth_date'];

    public function __construct(
        private readonly DossierWriter $writer,
        private readonly Enrolments $enrolments,
        private readonly FundingWriter $fundings,
        private readonly Trainees $trainees,
        private readonly Trainings $trainings,
        private readonly Funders $funders,
    ) {}

    /**
     * @param  array<string, mixed>  $data  company_id, unit_price, entered_on, funding, trainees
     * @return array{dossiers: int, enrolled: int, waitlisted: int}
     *
     * @throws ValidationException
     */
    public function create(User $by, TrainingSession $session, array $data): array
    {
        $funding = is_array($data['funding'] ?? null) ? $data['funding'] : null;
        $enteredOn = is_string($data['entered_on'] ?? null) && trim($data['entered_on']) !== '' ? trim($data['entered_on']) : null;
        Validator::make([...$data, 'funding' => $funding, 'entered_on' => $enteredOn], [
            'trainees' => ['required', 'array', 'list', 'max:'.self::MAX],
            'unit_price' => ['required', 'string', 'regex:/^\s*\d[\d\s\x{00A0}\x{202F}]*([.,]\d{1,2})?\s*$/u'],
            'company_id' => ['nullable', 'uuid'],
            'entered_on' => ['nullable', 'date_format:Y-m-d'],
            'funding' => ['nullable', 'array'],
            'funding.funder_organisation_id' => ['required_with:funding', 'nullable', 'uuid'],
            'funding.funding_type_id' => ['required_with:funding', 'nullable', 'uuid'],
            'funding.status' => ['required_with:funding', 'nullable', Rule::enum(FundingStatus::class)],
            'funding.proposal' => ['nullable', 'string', 'max:50'],
        ], [
            'trainees.required' => GroupEnrolment::EMPTY,
            'trainees.max' => 'Au plus '.self::MAX.' personnes à la fois.',
            'trainees.*' => GroupEnrolment::EMPTY,
            'unit_price.*' => 'Indiquez le prix par stagiaire (ex. 2 400,00).',
            'company_id.*' => 'Société inconnue.',
            'entered_on.*' => 'Date d\'entrée invalide.',
            'funding.funder_organisation_id.*' => 'Choisissez le financeur.',
            'funding.funding_type_id.*' => 'Choisissez le type de financeur.',
            'funding.status.*' => 'Choisissez l\'état du financement.',
            'funding.proposal.*' => 'Proposition de financement invalide.',
            'funding.*' => 'Financement invalide.',
        ])->validate();
        /** @var list<mixed> $trainees */
        $trainees = $data['trainees'];

        $training = $this->trainings->find($session->training_id);
        if ($training === null) {
            throw ValidationException::withMessages(['training_session_id' => 'La formation de cette session est introuvable.']);
        }
        if (! SessionsVisibility::allowsDas($by, Permissions::DOSSIERS_UPDATE, $training->das_id)) {
            throw ValidationException::withMessages(['training_session_id' => DossierController::OUTSIDE_DAS]);
        }
        $companyId = is_string($data['company_id'] ?? null) && $data['company_id'] !== '' ? $data['company_id']
            : Company::query()->where('is_default', true)->value('id');
        $price = (string) $data['unit_price'];
        $paysDirectly = $funding === null ? false
            : (FunderDefaults::for([(string) $funding['funder_organisation_id']])[(string) $funding['funder_organisation_id']]['pays_directly'] ?? true);
        $proposal = $funding !== null && is_string($funding['proposal'] ?? null) && $funding['proposal'] !== '' ? $funding['proposal'] : null;
        if ($proposal !== null) {
            $proposed = FundingProposals::for($session->id, self::plannedMinutes($session), $by);
            if ($proposed === null || $proposed['name'] !== $proposal || $proposed['funder_organisation_id'] !== $funding['funder_organisation_id']) {
                throw ValidationException::withMessages(['funding.proposal' => 'Le financeur n\'est pas celui du marché de cette session : décochez « Financé par le marché ».']);
            }
        }

        return DB::transaction(function () use ($by, $session, $trainees, $training, $companyId, $price, $enteredOn, $funding, $paysDirectly, $proposal): array {
            $errors = [];
            $counts = ['dossiers' => 0, 'enrolled' => 0, 'waitlisted' => 0];
            $seen = [];
            $created = [];
            $fundingIds = [];
            foreach ($trainees as $j => $trainee) {
                $trainee = is_array($trainee) ? $trainee : [];
                try {
                    $personId = $this->person($trainee, $training->das_id, $created);
                    if (isset($seen[$personId])) {
                        throw ValidationException::withMessages(['person' => self::TWICE]);
                    }
                    $seen[$personId] = true;
                    $dossier = $this->writer->create([
                        'company_id' => $companyId,
                        'account_person_id' => $personId,
                        'responsible_user_id' => $by->id,
                        'das_id' => $training->das_id,
                        'lines' => [[
                            'kind' => DossierLine::TRAINING, 'training_id' => $training->id, 'label' => $training->title,
                            'quantity' => '1', 'unit' => 'forfait', 'unit_price' => $price, 'discount_percent' => '',
                            'pricing_mode' => DossierLine::PER_TRAINEE,
                        ]],
                    ]);
                    $counts['dossiers']++;
                    $enrolment = $this->enrolments->enrol($dossier, $dossier->lines()->firstOrFail(), $session, $personId, ['entered_on' => $enteredOn]);
                    $counts[$enrolment->status === EnrolmentStatus::Waitlisted ? 'waitlisted' : 'enrolled']++;
                    if ($funding !== null) {
                        $fundingIds[] = $this->fundings->create($dossier, [
                            'funder_organisation_id' => $funding['funder_organisation_id'], 'funder_person_id' => null,
                            'funding_type_id' => $funding['funding_type_id'], 'target' => null,
                            'dossier_line_id' => null, 'enrolment_id' => null,
                            'amount' => $price, 'status' => $funding['status'],
                            'agreement_number' => null, 'agreed_on' => null, 'notes' => null,
                            'pays_directly' => $paysDirectly,
                        ])->id;
                    }
                } catch (ValidationException $e) {
                    foreach ($e->errors() as $key => $messages) {
                        $errors[self::key($j, (string) $key)] = $messages;
                    }
                }
            }
            if ($errors !== []) {
                // Nothing of the batch is kept.
                throw ValidationException::withMessages($errors);
            }
            if ($proposal !== null) {
                try {
                    FundingProposals::attach($proposal, $session->id, $fundingIds, $by);
                } catch (ValidationException $e) {
                    throw ValidationException::withMessages(['funding.proposal' => array_merge(...array_values($e->errors()))]);
                }
            }

            return $counts;
        });
    }

    /**
     * The choices of the dialog: price per trainee (the particulier price of
     * the training, else its company price, typed in French), companies (the
     * default first), funders of the CRM, funding types and states, and the
     * funding another module proposes (FundingProposals: the buyer of the
     * market, agreed, at the price of the lot; unit_price null when typed).
     *
     * @return array<string, mixed>
     */
    public function options(TrainingSession $session, User $viewer): array
    {
        $training = $this->trainings->find($session->training_id);
        $cents = $training === null ? null : ($training->price_individual_cents ?? $training->price_company_cents);
        $funders = array_map(fn (array $f) => ['value' => $f['id'], 'label' => $f['name']], $this->funders->all());
        $proposed = FundingProposals::for($session->id, self::plannedMinutes($session), $viewer);
        $proposal = null;
        if ($proposed !== null) {
            $proposal = [
                'name' => $proposed['name'],
                'label' => $proposed['label'],
                'funder_organisation_id' => $proposed['funder_organisation_id'],
                'funding_type_id' => $proposed['funding_type_id'],
                'status' => FundingStatus::Agreed->value,
                'unit_price' => $proposed['amount_cents'] === null ? null : Amounts::french($proposed['amount_cents']),
            ];
            if (! in_array($proposed['funder_organisation_id'], array_column($funders, 'value'), true)) {
                $funders[] = ['value' => $proposed['funder_organisation_id'], 'label' => $proposed['funder_label']];
            }
        }

        return [
            'unit_price' => $cents === null ? '' : Amounts::french($cents),
            'companies' => Company::query()->orderByDesc('is_default')->orderBy('name')->get(['id', 'name'])
                ->map(fn (Company $c) => ['value' => $c->id, 'label' => $c->name])->values()->all(),
            'funders' => $funders,
            'funding_types' => SessionListQuery::reference(ReferenceList::FundingType),
            'funding_statuses' => FundingStatus::options(),
            'funding_status' => FundingStatus::Requested->value,
            'proposal' => $proposal,
        ];
    }

    /** The minutes planned for a new trainee: those of the session. */
    private static function plannedMinutes(TrainingSession $session): int
    {
        return $session->planned_hours === null ? 0
            : BigDecimal::of($session->planned_hours)->multipliedBy(60)->toScale(0, RoundingMode::HALF_UP)->toInt();
    }

    /**
     * « 3 dossiers créés, 2 stagiaires inscrits, 1 en liste d'attente. »
     *
     * @param  array{dossiers: int, enrolled: int, waitlisted: int}  $counts
     */
    public static function summary(array $counts): string
    {
        $dossiers = $counts['dossiers'] > 1 ? "{$counts['dossiers']} dossiers créés" : "{$counts['dossiers']} dossier créé";

        return $dossiers.', '.lcfirst(GroupEnrolment::summary(['enrolled' => $counts['enrolled'], 'waitlisted' => $counts['waitlisted']]));
    }

    /**
     * The person of a line, flagged « Particulier »: an existing one, or one
     * created (once per ref).
     *
     * @param  array<array-key, mixed>  $trainee
     * @param  array<string, string>  $created  ref => person id
     *
     * @throws ValidationException
     */
    private function person(array $trainee, string $dasId, array &$created): string
    {
        if (is_string($trainee['person_id'] ?? null) && $trainee['person_id'] !== '') {
            if (! $this->trainees->markIndividual($trainee['person_id'])) {
                throw ValidationException::withMessages(['person' => 'Personne introuvable.']);
            }
            $this->trainees->addDas($trainee['person_id'], $dasId);

            return $trainee['person_id'];
        }
        $input = $trainee['new_person'] ?? null;
        if (! is_array($input)) {
            throw ValidationException::withMessages(['person' => 'Choisissez la personne.']);
        }
        $ref = is_string($input['ref'] ?? null) && trim($input['ref']) !== '' ? mb_substr(trim($input['ref']), 0, 100) : null;
        if ($ref !== null && isset($created[$ref])) {
            return $created[$ref];
        }
        try {
            $id = $this->trainees->create([
                ...array_intersect_key($input, array_flip(self::NEW_PERSON_FIELDS)),
                'is_individual' => true,
                'das_ids' => [$dasId],
                'confirm_duplicate' => filter_var($input['confirm_duplicate'] ?? false, FILTER_VALIDATE_BOOLEAN),
            ]);
        } catch (DuplicateTrainee $e) {
            throw ValidationException::withMessages(['person' => GroupEnrolment::duplicateMessage($e)]);
        } catch (ValidationException $e) {
            $messages = [];
            foreach ($e->errors() as $key => $errors) {
                $messages["new_person.{$key}"] = $errors;
            }
            throw ValidationException::withMessages($messages);
        }
        if ($ref !== null) {
            $created[$ref] = $id;
        }

        return $id;
    }

    /**
     * Where an error of person $j goes: the price, the company and the
     * funding are the batch's.
     */
    private static function key(int $j, string $key): string
    {
        return match (true) {
            in_array($key, ['person', 'person_id', 'account', 'account_person_id'], true) => "trainees.{$j}",
            str_starts_with($key, 'new_person.') => "trainees.{$j}.{$key}",
            str_starts_with($key, 'lines.') && str_ends_with($key, 'unit_price'), $key === 'amount' => 'unit_price',
            $key === 'company_id' => 'company_id',
            in_array($key, ['funder_organisation_id', 'funder_person_id', 'funder', 'funding_type_id', 'status', 'pays_directly'], true) => "funding.{$key}",
            in_array($key, ['training_session_id', 'das_id', 'dossier_line_id'], true) || str_starts_with($key, 'lines.') => 'training_session_id',
            default => "trainees.{$j}.{$key}",
        };
    }
}
