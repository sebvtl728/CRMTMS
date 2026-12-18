<?php

namespace App\Modules\Admissions\Support;

use App\Modules\Core\References\ReferenceItem;

/**
 * A received identity compared to a CRM person, field by field (the review
 * of the information meeting records and of the API receptions): the
 * fields whose two values are filled and differ.
 */
final class PersonComparison
{
    /** Labels of the compared fields. */
    public const LABELS = [
        'civility' => 'Civilité',
        'first_name' => 'Prénom',
        'last_name' => 'Nom',
        'birth_date' => 'Date de naissance',
        'email' => 'E-mail',
        'mobile' => 'Portable',
        'address_line1' => 'Adresse',
        'address_line2' => 'Complément d\'adresse',
        'postal_code' => 'Code postal',
        'city' => 'Ville',
        'education_level_id' => 'Niveau de diplôme',
        'professional_situation_id' => 'Situation',
    ];

    /** Fields holding a reference item (shown by their label). */
    public const REFERENCES = ['education_level_id', 'professional_situation_id'];

    /**
     * @param  array<string, mixed>  $crm  Trainees::comparable()
     * @param  array<string, mixed>  $data  the received values
     * @return list<array{field: string, label: string, crm: string, entry: string}>
     */
    public static function differences(array $crm, array $data): array
    {
        $labels = self::labels([...array_values(array_intersect_key($crm, array_flip(self::REFERENCES))), ...array_values(array_intersect_key($data, array_flip(self::REFERENCES)))]);
        $differences = [];
        foreach (self::LABELS as $field => $label) {
            $mine = $crm[$field] ?? null;
            $theirs = is_string($data[$field] ?? null) && $data[$field] !== '' ? $data[$field] : null;
            if ($mine === null || $theirs === null || self::same($field, $mine, $theirs)) {
                continue;
            }
            $show = fn (string $v) => in_array($field, self::REFERENCES, true) ? ($labels[$v] ?? '-') : $v;
            $differences[] = ['field' => $field, 'label' => $label, 'crm' => $show($mine), 'entry' => $show($theirs)];
        }

        return $differences;
    }

    private static function same(string $field, string $a, string $b): bool
    {
        if (in_array($field, ['email', 'first_name', 'last_name', 'city'], true)) {
            return mb_strtolower(trim($a)) === mb_strtolower(trim($b));
        }
        if (in_array($field, ['mobile', 'postal_code'], true)) {
            return preg_replace('/\D/', '', $a) === preg_replace('/\D/', '', $b);
        }

        return trim($a) === trim($b);
    }

    /**
     * @param  list<mixed>  $ids
     * @return array<string, string>
     */
    public static function labels(array $ids): array
    {
        /** @var array<string, string> */
        return ReferenceItem::query()->whereIn('id', array_values(array_filter($ids, 'is_string')))->pluck('label', 'id')->all();
    }
}
