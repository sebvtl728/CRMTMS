<?php

namespace App\Modules\Core\References;

/**
 * The closed lists of the Région trainee import (LOCAL TRUST FORPRO SEM,
 * Atexo), read from database/data/region_lists.json (converted from the
 * « Format d'import » XLS). Each value becomes a reference item of the
 * organisme, its Région key in meta.region_key.
 */
final class RegionLists
{
    /**
     * Values of an existing list proposed for a Région value (meta.proposed_from),
     * by code of the source item: Région list => [source list, [source code => Région key]].
     *
     * @var array<string, array{0: string, 1: array<string, string>}>
     */
    public const PROPOSED_FROM = [
        'region_professional_situation' => ['professional_situation', [
            'salarie' => '2', 'demandeur-demploi' => '4', 'independant' => '1', 'etudiant' => '5',
        ]],
        'region_school_level' => ['education_level', [
            'sans-diplome' => '7', 'niveau-3-cap-bep' => '6', 'niveau-4-baccalaureat' => '4', 'niveau-5-bac-2' => '3',
            'niveau-6-bac-3-bac-4' => '2', 'niveau-7-bac-5' => '1', 'niveau-8-doctorat' => '9',
        ]],
    ];

    /** @var array<string, list<array{key: string, label: string}>>|null */
    private static ?array $items = null;

    /**
     * Cleaned values, in the order of the XLS; a value without key or a label
     * already seen in its list is dropped.
     *
     * @return array<string, list<array{key: string, label: string}>>
     */
    public static function items(): array
    {
        if (self::$items !== null) {
            return self::$items;
        }

        /** @var array{lists: array<string, list<array{0: string, 1: string}>>} $data */
        $data = json_decode((string) file_get_contents(database_path('data/region_lists.json')), true, flags: JSON_THROW_ON_ERROR);
        self::$items = [];
        foreach ($data['lists'] as $list => $rows) {
            $seen = [];
            self::$items[$list] = [];
            foreach ($rows as [$key, $raw]) {
                $label = self::clean($raw);
                if ($key === '' || $label === '' || isset($seen[mb_strtolower($label)])) {
                    continue;
                }
                $seen[mb_strtolower($label)] = true;
                self::$items[$list][] = ['key' => $key, 'label' => $label];
            }
        }

        return self::$items;
    }

    /** « 4 - demandeur d'emploi » → « demandeur d'emploi » ; « a', 'b » → « a » ; « \' » → « ' ». */
    public static function clean(string $raw): string
    {
        $label = explode("', '", $raw, 2)[0];
        $label = str_replace("\\'", "'", $label);
        $label = (string) preg_replace(['/^\s*\d+\s*-\s*/u', '/^\s*-\s*-\s*/u'], '', $label);

        return trim((string) preg_replace('/\s+/u', ' ', $label));
    }
}
