<?php

namespace App\Modules\Admissions\InfoMeetings;

use App\Modules\Admissions\CustomFields\CustomFieldValues;
use App\Modules\Admissions\Support\Rules;
use App\Modules\Core\CustomFields\CustomFieldDefinition;
use App\Modules\Core\CustomFields\CustomFieldDefinitions;
use App\Modules\Core\CustomFields\CustomFieldType;
use App\Modules\Core\References\ReferenceItem;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Crm\People\PersonRequest;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * The record of an attendee (spec § 5.3): the same fields on the public
 * form and in « Ajouter une personne ». Custom fields of the candidatures,
 * neither file nor sensitive (social security number), all optional here.
 */
final class EntryForm
{
    /** Identity and contact fields kept in the record (and compared to the CRM). */
    public const PERSON_FIELDS = [
        'civility', 'first_name', 'last_name', 'birth_date', 'mobile', 'email',
        'address_line1', 'address_line2', 'postal_code', 'city', 'professional_situation_id', 'education_level_id',
    ];

    /** Fields kept for the candidatures. */
    public const CANDIDATURE_FIELDS = ['last_diploma', 'france_travail_id', 'custom_values', 'training_ids'];

    /**
     * Props of the form.
     *
     * @return array<string, mixed>
     */
    public static function fields(InfoMeeting $meeting): array
    {
        $items = fn (ReferenceList $list) => ReferenceItem::options($list)->map(fn (ReferenceItem $i) => ['value' => $i->id, 'label' => $i->label])->values()->all();

        return [
            'trainings' => array_map(fn (array $t) => ['value' => $t['id'], 'label' => $t['title']], InfoMeetingPresenter::trainings($meeting->trainingIds())),
            'situations' => $items(ReferenceList::ProfessionalSituation),
            'education_levels' => $items(ReferenceList::EducationLevel),
            'civilities' => [['value' => 'Mme', 'label' => 'Madame'], ['value' => 'M.', 'label' => 'Monsieur']],
            'custom_fields' => self::customFields()->map(fn (CustomFieldDefinition $f) => [
                'id' => $f->id,
                'label' => $f->label,
                'type' => $f->type->value,
                'options' => $f->options,
            ])->values()->all(),
        ];
    }

    /**
     * Checks a typed record; the clean values (no consent).
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public static function validate(InfoMeeting $meeting, array $input, bool $requireConsent = true): array
    {
        $identity = PersonRequest::normalise(array_intersect_key($input, array_flip(['civility', 'first_name', 'last_name', 'birth_date', 'mobile', 'email', 'address_line1', 'address_line2', 'postal_code', 'city'])));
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
        $valid = Validator::make($data, $rules, [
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

        return $clean;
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
