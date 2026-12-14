<?php

namespace App\Modules\Marches\Region;

use App\Modules\Core\References\ReferenceList;
use App\Modules\Core\Users\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Région prescriber codes of organisations (Marchés M6b): « type +
 * department + key » of the prescriber column of the trainee import.
 */
final class PrescriberCodes
{
    /**
     * @param  list<string>  $ids
     * @return array<string, array{prescriber_type_id: string, department: ?string, region_key: ?string}>
     */
    public function forOrganisations(array $ids): array
    {
        $ids = array_values(array_filter($ids, fn ($id) => Str::isUuid($id)));
        if ($ids === []) {
            return [];
        }

        return RegionPrescriberCode::query()->whereIn('organisation_id', $ids)->get()
            ->mapWithKeys(fn (RegionPrescriberCode $c) => [$c->organisation_id => [
                'prescriber_type_id' => $c->prescriber_type_id,
                'department' => $c->department,
                'region_key' => $c->region_key,
            ]])->all();
    }

    /** @param array<string, mixed> $data */
    public function save(string $organisationId, array $data, User $by): RegionPrescriberCode
    {
        $current = RegionPrescriberCode::query()->where('organisation_id', $organisationId)->first();
        $data['department'] = ($d = strtoupper(trim((string) ($data['department'] ?? '')))) === '' ? null : $d;
        $data['region_key'] = ($k = trim((string) ($data['region_key'] ?? ''))) === '' ? null : $k;
        $values = Validator::make($data, [
            'prescriber_type_id' => ['required', 'bail', 'uuid', Rule::exists('reference_items', 'id')->where('list', ReferenceList::RegionPrescriberType->value)
                ->whereNull('deleted_at')->where(fn ($q) => $q->where('is_active', true)->orWhere('id', $current?->prescriber_type_id))],
            'department' => ['nullable', 'regex:/^(\d{2}|2A|2B)$/'],
            'region_key' => ['nullable', 'string', 'max:20'],
        ], [
            'prescriber_type_id.required' => 'Choisissez le type de prescripteur.',
            'prescriber_type_id.*' => 'Valeur inconnue.',
            'department.regex' => 'Département sur 2 caractères (ex. 44).',
            'region_key.max' => 'La clé Région ne dépasse pas 20 caractères.',
        ])->validate();

        return DB::transaction(fn () => RegionPrescriberCode::query()->updateOrCreate(
            ['organisation_id' => $organisationId],
            [...$values, 'updated_by' => $by->getKey()],
        ));
    }

    /** The department proposed from a postal code: its first two digits; none for Corsica (20…) and overseas (97…, 98…). */
    public static function proposedDepartment(?string $postalCode): ?string
    {
        $code = trim((string) $postalCode);
        if (preg_match('/^\d{5}$/', $code) !== 1 || in_array(substr($code, 0, 2), ['20', '97', '98'], true)) {
            return null;
        }

        return substr($code, 0, 2);
    }
}
