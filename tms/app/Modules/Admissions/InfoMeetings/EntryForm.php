<?php

namespace App\Modules\Admissions\InfoMeetings;

use App\Modules\Admissions\Candidatures\EntrySituation;
use App\Modules\Admissions\CustomFields\CustomFieldValues;
use App\Modules\Admissions\Support\Rules;
use App\Modules\Catalogue\Trainings;
use App\Modules\Core\CustomFields\CustomFieldDefinition;
use App\Modules\Core\CustomFields\CustomFieldDefinitions;
use App\Modules\Core\CustomFields\CustomFieldType;
use App\Modules\Core\Geo\Countries;
use App\Modules\Core\Identity\Nir;
use App\Modules\Core\References\ReferenceItem;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Crm\Public\Trainees;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * The record of an attendee (spec § 5.3): the same fields on the public
 * form and in « Ajouter une personne ». Custom fields of the candidatures,
 * neither file nor sensitive (social security number), all optional here.
 * When a training of the meeting asks the Région data (Trainings::
 * asksRegionData), the « Votre situation » part (key « region »): the
 * administrative identity of the person (NIR included) and the situation at
 * entry of the candidature (EntrySituation), all optional.
 */
final class EntryForm
{
    /** Identity and contact fields kept in the record (and compared to the CRM). */
    public const PERSON_FIELDS = [
        'civility', 'first_name', 'last_name', 'birth_date', 'mobile', 'email',
        'address_line1', 'address_line2', 'postal_code', 'city', 'professional_situation_id', 'education_level_id',
    ];

    /** Labels of the « Votre situation » part, for the review. */
    private const REGION_LABELS = [
        'birth_name' => 'Nom de naissance',
        'nationality' => 'Nationalité',
        'birth_country' => 'Pays de naissance',
        'birth_place' => 'Commune de naissance',
        'birth_insee_code' => 'Code INSEE de la commune de naissance',
        'nir' => 'N° de sécurité sociale',
        'france_travail_registered' => 'Inscrit(e) à France Travail',
        'france_travail_registered_on' => 'Date d\'inscription à France Travail',
        'are_beneficiary' => 'Bénéficiaire de l\'ARE',
        'rsa_beneficiary' => 'Bénéficiaire du RSA',
        'aah_beneficiary' => 'Bénéficiaire de l\'AAH',
        'other_allowance_beneficiary' => 'Bénéficiaire d\'une autre allocation',
        'recent_school_leaver' => 'Sorti(e) du système scolaire depuis moins d\'un an',
        'last_class_id' => 'Dernière classe suivie',
        'last_class_year' => 'Année de la dernière classe',
        'certification_id' => 'Certification la plus élevée obtenue',
        'certification_level_id' => 'Niveau de cette certification',
        'certification_year' => 'Année d\'obtention',
        'last_job_title' => 'Dernier emploi occupé',
        'socio_category_id' => 'Catégorie socioprofessionnelle de ce dernier emploi',
        'contract_type_id' => 'Type de contrat',
        'contract_duration_id' => 'Durée du dernier contrat',
        'contract_end_year' => 'Année de fin de ce contrat',
        'professional_domain_id' => 'Domaine de la plus longue expérience professionnelle',
    ];

    /** Fields kept for the candidatures. */
    public const CANDIDATURE_FIELDS = ['last_diploma', 'france_travail_id', 'custom_values', 'training_ids'];

    /**
     * Props of the form; the NIR field only $withNir (the public form, or a
     * user with admissions.sensitive.view).
     *
     * @return array<string, mixed>
     */
    public static function fields(InfoMeeting $meeting, bool $withNir = true): array
    {
        $items = fn (ReferenceList $list) => ReferenceItem::options($list)->map(fn (ReferenceItem $i) => ['value' => $i->id, 'label' => $i->label])->values()->all();

        return [
            'training_options' => array_map(fn (array $t) => ['value' => $t['id'], 'label' => $t['title']], InfoMeetingPresenter::trainings($meeting->trainingIds())),
            'situations' => $items(ReferenceList::ProfessionalSituation),
            'education_levels' => $items(ReferenceList::EducationLevel),
            'civilities' => [['value' => 'Mme', 'label' => 'Madame'], ['value' => 'M.', 'label' => 'Monsieur']],
            'custom_fields' => self::customFields()->map(fn (CustomFieldDefinition $f) => [
                'id' => $f->id,
                'label' => $f->label,
                'type' => $f->type->value,
                'options' => $f->options,
            ])->values()->all(),
            // « Votre situation »: null when no training of the meeting asks the Région data.
            'region' => self::asksRegionData($meeting) ? ['lists' => EntrySituation::options(), 'countries' => Countries::all(), 'nir' => $withNir,
                // Trainings funded by the Région: ticking one makes REQUIRED_FOR_REGION compulsory.
                'required_for' => app(Trainings::class)->fundedByRegion($meeting->trainingIds())] : null,
        ];
    }

    /**
     * The answers the Région notice requires that the candidate can give
     * (nationality, France Travail, allowances, schooling, certification,
     * last job category): compulsory on the public form once a training
     * funded by the Région is ticked. The others stay optional; the team
     * completes the Région form of the dossier.
     */
    public const REQUIRED_FOR_REGION = [
        'nationality', 'france_travail_registered', 'are_beneficiary', 'other_allowance_beneficiary', 'rsa_beneficiary',
        'aah_beneficiary', 'recent_school_leaver', 'last_class_id', 'certification_id', 'certification_level_id', 'socio_category_id',
    ];

    public const REQUIRED_FOR_REGION_MESSAGE = 'Renseignement demandé pour une formation financée par la Région.';

    public static function asksRegionData(InfoMeeting $meeting): bool
    {
        return app(Trainings::class)->asksRegionData($meeting->trainingIds());
    }

    /**
     * The « Votre situation » part typed, labelled for the review: answered
     * values only, lists and countries by their labels, the NIR as « renseigné ».
     *
     * @param  array<string, mixed>  $region
     * @return list<array{label: string, value: string}>
     */
    public static function regionRows(array $region): array
    {
        $ids = array_values(array_filter(array_map(fn (string $k) => $region[$k] ?? null, array_keys(EntrySituation::LISTS)), 'is_string'));
        $labels = $ids === [] ? [] : ReferenceItem::withTrashed()->whereKey($ids)->pluck('label', 'id')->all();
        $rows = [];
        foreach (self::REGION_LABELS as $key => $label) {
            $value = $region[$key] ?? null;
            if ($value === null || $value === '') {
                continue;
            }
            $shown = match (true) {
                $key === 'nir' => 'renseigné',
                in_array($key, ['nationality', 'birth_country'], true) => Countries::label((string) $value) ?? (string) $value,
                array_key_exists($key, EntrySituation::LISTS) => $labels[$value] ?? '-',
                is_bool($value) => $value ? 'Oui' : 'Non',
                $key === 'france_travail_registered_on' => CarbonImmutable::parse((string) $value)->format('d/m/Y'),
                default => (string) $value,
            };
            $rows[] = ['label' => $label, 'value' => $shown];
        }

        return $rows;
    }

    /**
     * Checks a typed record; the clean values (no consent).
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public static function validate(InfoMeeting $meeting, array $input, bool $requireConsent = true): array
    {
        $identity = Trainees::normalise(array_intersect_key($input, array_flip(['civility', 'first_name', 'last_name', 'birth_date', 'mobile', 'email', 'address_line1', 'address_line2', 'postal_code', 'city'])));
        $data = [...$input, ...$identity];
        $rules = [
            'civility' => ['nullable', Rule::in(['M.', 'Mme'])],
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'birth_date' => ['required', 'date_format:Y-m-d', 'before:today', 'after:1900-01-01'],
            'mobile' => ['required', 'string', 'max:30'],
            'email' => ['required', 'email', 'max:254'],
            'address_line1' => ['nullable', 'string', 'max:255'],
            'address_line2' => ['nullable', 'string', 'max:255'],
            'postal_code' => ['required', 'string', 'max:10'],
            'city' => ['required', 'string', 'max:100'],
            'professional_situation_id' => ['required', ...Rules::item(ReferenceList::ProfessionalSituation)],
            'education_level_id' => ['required', ...Rules::item(ReferenceList::EducationLevel)],
            'last_diploma' => ['nullable', 'string', 'max:255'],
            'france_travail_id' => ['nullable', 'string', 'max:30'],
            'training_ids' => ['required', 'array', 'min:1'],
            'training_ids.*' => ['distinct', 'string', Rule::in($meeting->trainingIds())],
            'custom_values' => ['nullable', 'array'],
        ];
        if ($requireConsent) {
            $rules['consent'] = ['accepted'];
        }
        $asks = self::asksRegionData($meeting);
        $region = $asks && is_array($input['region'] ?? null) ? self::trimmed($input['region']) : null;
        // The public form, a ticked training funded by the Région: the notice's answers are compulsory.
        $ticked = is_array($input['training_ids'] ?? null) ? array_values(array_filter($input['training_ids'], 'is_string')) : [];
        $regionRequired = $asks && $requireConsent
            && array_intersect($ticked, app(Trainings::class)->fundedByRegion($meeting->trainingIds())) !== [];
        if ($regionRequired) {
            $region ??= [];
        }
        $regionMessages = [];
        if ($region !== null) {
            $data['region'] = $region;
            $rules['region'] = ['array'];
            foreach ([...Trainees::identityRules(), ...EntrySituation::rules()] as $key => $keyRules) {
                $rules["region.{$key}"] = $keyRules;
            }
            foreach ([...Trainees::IDENTITY_MESSAGES, ...EntrySituation::messages()] as $key => $message) {
                $regionMessages["region.{$key}"] = $message;
            }
            if ($regionRequired) {
                foreach (self::REQUIRED_FOR_REGION as $key) {
                    $rules["region.{$key}"] = ['required', ...array_values(array_filter($rules["region.{$key}"], fn ($rule) => $rule !== 'nullable'))];
                    $regionMessages["region.{$key}.required"] = self::REQUIRED_FOR_REGION_MESSAGE;
                }
            }
        }
        $valid = Validator::make($data, $rules, [
            ...$regionMessages,
            'region.*.boolean' => 'Valeur invalide.',
            'region.*.uuid' => 'Valeur inconnue.',
            'region.*.exists' => 'Valeur inconnue.',
            'region.*.date_format' => 'Date invalide.',
            'first_name.required' => 'Indiquez le prénom.',
            'last_name.required' => 'Indiquez le nom.',
            'birth_date.required' => 'Indiquez la date de naissance.',
            'birth_date.*' => 'Date de naissance invalide.',
            'mobile.required' => 'Indiquez le téléphone portable.',
            'email.required' => 'Indiquez l\'adresse e-mail.',
            'email.email' => 'Adresse e-mail invalide.',
            'postal_code.required' => 'Indiquez le code postal.',
            'city.required' => 'Indiquez la ville.',
            'professional_situation_id.required' => 'Choisissez la situation actuelle.',
            'professional_situation_id.*' => 'Situation inconnue.',
            'education_level_id.required' => 'Choisissez le niveau de diplôme.',
            'education_level_id.*' => 'Niveau inconnu.',
            'training_ids.required' => 'Cochez au moins une formation.',
            'training_ids.min' => 'Cochez au moins une formation.',
            'training_ids.*.*' => 'Cette formation n\'est pas présentée à cette info collective.',
            'consent.accepted' => 'Votre accord est nécessaire pour transmettre la fiche.',
            '*.max' => 'Ce champ est trop long.',
        ])->validate();

        $custom = [];
        $allowed = self::customFields()->pluck('id')->all();
        $typed = is_array($valid['custom_values'] ?? null) ? array_intersect_key($valid['custom_values'], array_flip($allowed)) : [];
        if ($typed !== []) {
            $custom = array_filter(CustomFieldValues::validate(CustomFieldValues::ENTITY, $typed, false), fn ($v) => $v !== null);
        }

        $clean = [];
        foreach ([...self::PERSON_FIELDS, 'last_diploma', 'france_travail_id'] as $key) {
            $value = $valid[$key] ?? null;
            $clean[$key] = is_string($value) && trim($value) === '' ? null : $value;
        }
        $clean['training_ids'] = array_values(array_unique($valid['training_ids']));
        $clean['custom_values'] = $custom;
        if ($region !== null) {
            $clean['region'] = self::cleanRegion(array_intersect_key($valid['region'] ?? [], array_flip([...Trainees::ADMINISTRATIVE, ...EntrySituation::FIELDS])));
        }

        return $clean;
    }

    /**
     * @param  array<mixed>  $values
     * @return array<string, mixed>
     */
    private static function trimmed(array $values): array
    {
        $out = [];
        foreach ($values as $key => $value) {
            if (is_string($value)) {
                $value = trim($value);
                $value = $value === '' ? null : $value;
            }
            $out[(string) $key] = $value;
        }

        return $out;
    }

    /**
     * The checked « Votre situation » values to keep: NIR on 13 characters,
     * INSEE code uppercased, booleans and years cast, unanswered ones dropped.
     *
     * @param  array<string, mixed>  $region
     * @return array<string, mixed>
     */
    private static function cleanRegion(array $region): array
    {
        if (isset($region['nir'])) {
            $region['nir'] = Nir::parse((string) $region['nir']);
        }
        if (isset($region['birth_insee_code'])) {
            $region['birth_insee_code'] = strtoupper((string) $region['birth_insee_code']);
        }

        return array_filter(EntrySituation::cast($region), fn ($v) => $v !== null);
    }

    /**
     * The custom fields of the candidatures offered on the form.
     *
     * @return Collection<int, CustomFieldDefinition>
     */
    private static function customFields(): Collection
    {
        return app(CustomFieldDefinitions::class)->active(CustomFieldValues::ENTITY)
            ->reject(fn (CustomFieldDefinition $f) => $f->type === CustomFieldType::File || $f->type->sensitive())
            ->values();
    }
}
