<?php

namespace App\Modules\Marches\Region;

use App\Modules\Core\References\ReferenceItem;

/**
 * The Région forms of a person in the GDPR flows of the CRM (FicheLinks):
 * deleted on anonymisation, moved on a merge, exported (labels of the lists,
 * never the NIR, which lives on the person).
 */
final class RegionPersonData
{
    /** @param list<string> $personIds */
    public static function anonymise(array $personIds): void
    {
        if ($personIds !== []) {
            RegionEntryForm::query()->whereIn('person_id', $personIds)->delete();
        }
    }

    public static function merge(string $type, string $keepId, string $dropId): void
    {
        if ($type === 'person') {
            RegionEntryForm::query()->where('person_id', $dropId)->update(['person_id' => $keepId]);
        }
    }

    /** @return array{region_fiches: list<array<string, mixed>>} */
    public static function export(string $personId): array
    {
        $forms = RegionEntryForm::query()->where('person_id', $personId)->orderBy('created_at')->get();
        $ids = $forms->flatMap(fn (RegionEntryForm $f) => array_values($f->only(array_keys(RegionEntryForm::LISTS))))->filter()->unique()->values()->all();
        $labels = ReferenceItem::withTrashed()->whereKey($ids)->pluck('label', 'id');

        return ['region_fiches' => $forms->map(function (RegionEntryForm $f) use ($labels): array {
            $row = ['inscription' => $f->enrolment_id];
            foreach (RegionEntryForm::TEXTS as $column => $max) {
                $row[$column] = $f->getAttribute($column);
            }
            foreach (RegionEntryForm::BOOLEANS as $column) {
                $row[$column] = $f->getAttribute($column);
            }
            foreach (RegionEntryForm::YEARS as $column) {
                $row[$column] = $f->getAttribute($column);
            }
            $row['france_travail_registered_on'] = $f->france_travail_registered_on?->toDateString();
            foreach (array_keys(RegionEntryForm::LISTS) as $column) {
                $id = $f->getAttribute($column);
                $row[substr($column, 0, -3)] = $id === null ? null : ($labels[$id] ?? null);
            }
            $row['enregistree_le'] = $f->saved_at?->toIso8601String();
            $row['exportee_le'] = $f->exported_at?->toIso8601String();

            return $row;
        })->values()->all()];
    }
}
