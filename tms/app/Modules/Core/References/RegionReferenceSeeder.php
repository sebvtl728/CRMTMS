<?php

namespace App\Modules\Core\References;

/**
 * Seeds the Région lists (RegionLists) for the current organisme: code
 * « r<key> », meta {region_key, proposed_from?}. Idempotent: an item is
 * matched on (list, code), deleted ones included; an existing item (renamed,
 * deactivated or deleted by the organisme) is never touched.
 */
final class RegionReferenceSeeder
{
    public static function run(): void
    {
        foreach (RegionLists::items() as $list => $values) {
            $proposed = self::proposedFrom($list);
            $existing = ReferenceItem::withTrashed()->where('list', $list)->pluck('code')->flip();
            foreach ($values as $i => ['key' => $key, 'label' => $label]) {
                $code = 'r'.$key;
                if (isset($existing[$code])) {
                    continue;
                }
                ReferenceItem::create([
                    'list' => $list,
                    'code' => $code,
                    'label' => $label,
                    'position' => $i + 1,
                    'is_system' => false,
                    'meta' => ['region_key' => $key, ...(isset($proposed[$key]) ? ['proposed_from' => $proposed[$key]] : [])],
                ]);
            }
        }
    }

    /** @return array<string, list<string>> Région key => ids of the items proposing it */
    private static function proposedFrom(string $list): array
    {
        if (! isset(RegionLists::PROPOSED_FROM[$list])) {
            return [];
        }
        [$source, $codes] = RegionLists::PROPOSED_FROM[$list];
        $ids = ReferenceItem::query()->where('list', $source)->whereIn('code', array_keys($codes))->pluck('id', 'code');
        $proposed = [];
        foreach ($codes as $code => $key) {
            if (isset($ids[$code])) {
                $proposed[$key][] = (string) $ids[$code];
            }
        }

        return $proposed;
    }
}
