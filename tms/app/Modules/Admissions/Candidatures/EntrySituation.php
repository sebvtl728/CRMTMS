<?php

namespace App\Modules\Admissions\Candidatures;

use App\Modules\Admissions\Support\Rules;
use App\Modules\Core\References\ReferenceItem;
use App\Modules\Core\References\ReferenceList;
use Carbon\CarbonImmutable;

/**
 * The situation of a candidate at entry (Marchés M6b, Région trainee
 * import), kept on the candidature: France Travail, allowances, schooling,
 * certification, last job. Same names and formats as the Région form of
 * the enrolment (Marches), which proposes them. One definition for the
 * candidature page, the info meeting form and its review.
 */
final class EntrySituation
{
    /** Columns of a Région list => the list (certification level: the school levels, as the Région form). */
    public const LISTS = [
        'last_class_id' => ReferenceList::RegionLastClass,
        'certification_id' => ReferenceList::RegionCertification,
        'certification_level_id' => ReferenceList::RegionSchoolLevel,
        'socio_category_id' => ReferenceList::RegionSocioCategory,
        'contract_type_id' => ReferenceList::RegionContractType,
        'contract_duration_id' => ReferenceList::RegionContractDuration,
        'professional_domain_id' => ReferenceList::RegionProfessionalDomain,
    ];

    public const BOOLEANS = [
        'france_travail_registered', 'are_beneficiary', 'rsa_beneficiary', 'aah_beneficiary', 'other_allowance_beneficiary', 'recent_school_leaver',
    ];

    /** Years of the past (class, certification); the end of the last contract may be up to 5 years ahead. */
    public const YEARS = ['last_class_year', 'certification_year', 'contract_end_year'];

    public const FIELDS = [
        'france_travail_registered', 'france_travail_registered_on', 'are_beneficiary', 'rsa_beneficiary', 'aah_beneficiary',
        'other_allowance_beneficiary', 'recent_school_leaver', 'last_class_id', 'last_class_year', 'certification_id',
        'certification_level_id', 'certification_year', 'last_job_title', 'socio_category_id', 'contract_type_id',
        'contract_duration_id', 'contract_end_year', 'professional_domain_id',
    ];

    /** Personal values, journaled without value (allowances say as much as a disability). */
    public const PERSONAL = [
        'france_travail_registered_on', 'are_beneficiary', 'rsa_beneficiary', 'aah_beneficiary', 'other_allowance_beneficiary',
        'last_class_year', 'certification_year', 'last_job_title', 'contract_end_year',
    ];

    /**
     * Validation rules; a list value must be active, or the one $current holds.
     *
     * @return array<string, list<mixed>>
     */
    public static function rules(?Candidature $current = null): array
    {
        $year = (int) CarbonImmutable::now('Europe/Paris')->format('Y');
        $rules = [];
        foreach (self::BOOLEANS as $column) {
            $rules[$column] = ['nullable', 'boolean'];
        }
        $rules['france_travail_registered_on'] = ['nullable', 'date_format:Y-m-d', 'before_or_equal:'.CarbonImmutable::now('Europe/Paris')->toDateString(), 'after:1900-01-01'];
        $rules['last_class_year'] = ['nullable', 'integer', 'between:1900,'.$year];
        $rules['certification_year'] = ['nullable', 'integer', 'between:1900,'.$year];
        $rules['contract_end_year'] = ['nullable', 'integer', 'between:1900,'.($year + 5)];
        $rules['last_job_title'] = ['nullable', 'string', 'max:255'];
        foreach (self::LISTS as $column => $list) {
            $rules[$column] = ['nullable', ...Rules::item($list, $current?->getAttribute($column))];
        }

        return $rules;
    }

    /** @return array<string, string> */
    public static function messages(): array
    {
        return [
            'france_travail_registered_on.before_or_equal' => 'La date d\'inscription ne peut pas être dans le futur.',
            'france_travail_registered_on.after' => 'Date invalide.',
            'last_class_year.*' => 'Année invalide (4 chiffres, pas dans le futur).',
            'certification_year.*' => 'Année invalide (4 chiffres, pas dans le futur).',
            'contract_end_year.*' => 'Année invalide (4 chiffres).',
        ];
    }

    /**
     * Validated values cast for storage (booleans, years).
     *
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    public static function cast(array $values): array
    {
        foreach (self::BOOLEANS as $column) {
            if (array_key_exists($column, $values) && $values[$column] !== null) {
                $values[$column] = filter_var($values[$column], FILTER_VALIDATE_BOOLEAN);
            }
        }
        foreach (self::YEARS as $column) {
            if (array_key_exists($column, $values) && $values[$column] !== null) {
                $values[$column] = (int) $values[$column];
            }
        }

        return $values;
    }

    /**
     * The situation of a candidature, as its page and the forms read it.
     *
     * @return array<string, mixed>
     */
    public static function of(?Candidature $c): array
    {
        $out = [];
        foreach (self::FIELDS as $column) {
            $value = $c?->getAttribute($column);
            $out[$column] = $column === 'france_travail_registered_on' ? $c?->france_travail_registered_on?->toDateString() : $value;
        }

        return $out;
    }

    /**
     * The situation for the GDPR export: list values by their labels.
     *
     * @return array<string, mixed>
     */
    public static function export(Candidature $c): array
    {
        $out = self::of($c);
        $ids = array_values(array_filter(array_map(fn (string $column) => $out[$column], array_keys(self::LISTS))));
        $labels = $ids === [] ? [] : ReferenceItem::withTrashed()->whereKey($ids)->pluck('label', 'id')->all();
        foreach (array_keys(self::LISTS) as $column) {
            $out[$column] = $out[$column] === null ? null : ($labels[$out[$column]] ?? null);
        }

        return $out;
    }

    /**
     * Active values of each Région list (keyed by list), plus the ones $current holds.
     *
     * @return array<string, list<array{value: string, label: string}>>
     */
    public static function options(?Candidature $current = null): array
    {
        $lists = array_values(array_unique(array_map(fn (ReferenceList $l) => $l->value, self::LISTS)));
        $kept = $current === null ? [] : array_values(array_filter(array_map(fn (string $c) => $current->getAttribute($c), array_keys(self::LISTS))));
        $out = array_fill_keys($lists, []);
        $items = ReferenceItem::query()->whereIn('list', $lists)
            ->where(fn ($q) => $q->where('is_active', true)->when($kept !== [], fn ($q2) => $q2->orWhereIn('id', $kept)))
            ->orderBy('position')->get(['id', 'list', 'label']);
        foreach ($items as $item) {
            $out[$item->list->value][] = ['value' => (string) $item->id, 'label' => $item->label];
        }

        return $out;
    }
}
