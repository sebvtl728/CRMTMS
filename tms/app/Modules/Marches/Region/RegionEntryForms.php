<?php

namespace App\Modules\Marches\Region;

use App\Modules\Core\References\ReferenceItem;
use App\Modules\Core\Users\User;
use App\Modules\Crm\Public\Trainees;
use App\Modules\Marches\Commitments\CommitmentLot;
use App\Modules\Sessions\Public\EntryFacts;
use App\Modules\Sessions\Public\Prescriptions;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The Région form of an enrolment (Marchés M6b): opened once with proposals
 * taken from the person, the lot and the candidature (never written over a
 * value), then saved by the user, the keys sent only.
 *
 * @phpstan-import-type RegionEnrolment from RegionEnrolments
 */
final class RegionEntryForms
{
    /** Keys of the administrative identity, written on the person (Crm\Public\Trainees). */
    public const IDENTITY = ['birth_name', 'nationality', 'birth_country', 'birth_place', 'birth_insee_code', 'birth_date', 'nir'];

    /** Values of the situation at entry the candidature may propose (Sessions\Public\EntryFacts). */
    private const SITUATION = [
        'france_travail_registered', 'france_travail_registered_on', 'are_beneficiary', 'rsa_beneficiary', 'aah_beneficiary',
        'other_allowance_beneficiary', 'recent_school_leaver', 'last_class_id', 'last_class_year', 'certification_id',
        'certification_level_id', 'certification_year', 'last_job_title', 'socio_category_id', 'contract_type_id',
        'contract_duration_id', 'contract_end_year', 'professional_domain_id',
    ];

    private const CITY_MISMATCH = 'Cette ville ne correspond pas au code postal et au code INSEE.';

    /** @param RegionEnrolment $enrolment */
    public static function open(array $enrolment): RegionEntryForm
    {
        return DB::transaction(function () use ($enrolment): RegionEntryForm {
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ['region-entry-form:'.$enrolment['enrolment_id']]);
            $form = RegionEntryForm::query()->where('enrolment_id', $enrolment['enrolment_id'])->first();

            return $form ?? RegionEntryForm::query()->create([
                'enrolment_id' => $enrolment['enrolment_id'],
                'person_id' => $enrolment['person_id'],
                ...self::proposals($enrolment),
            ]);
        });
    }

    /**
     * The split address of the person, as a proposal (nothing written).
     *
     * @return array{street_number: ?string, street_extension_id: ?string, street_type_id: ?string, street_label: ?string, address_complement: ?string}
     */
    public static function proposeAddress(RegionEntryForm $form): array
    {
        $identity = app(Trainees::class)->identities([$form->person_id])[$form->person_id] ?? null;

        return self::address($identity['address_line1'] ?? null, $identity['address_line2'] ?? null, self::items());
    }

    /**
     * @param  array<string, mixed>  $data  keys sent by the form; an absent key is kept
     *
     * @throws ValidationException
     */
    public static function save(RegionEntryForm $form, array $data, User $by, bool $nir, bool $boe): RegionEntryForm
    {
        if (! $nir) {
            unset($data['nir']);
        }
        if (! $boe) {
            unset($data['boe_id']);
        }
        $values = self::validated($form, $data);
        $identity = array_intersect_key($data, array_flip(self::IDENTITY));
        $prescriber = is_array($data['prescriber'] ?? null) ? $data['prescriber'] : null;

        return DB::transaction(function () use ($form, $values, $identity, $prescriber, $by): RegionEntryForm {
            if ($identity !== []) {
                app(Trainees::class)->updateProfile($form->person_id, array_map(fn ($v) => $v === null ? null : (string) $v, $identity));
            }
            if ($prescriber !== null) {
                self::savePrescriber($form, $prescriber, $by);
            }
            $form->fill([...$values, 'saved_at' => now(), 'updated_by' => $by->getKey()])->save();

            return $form->refresh();
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    private static function validated(RegionEntryForm $form, array $data): array
    {
        foreach ($data as $key => $value) {
            if (is_string($value)) {
                $value = trim($value);
                $data[$key] = $value === '' ? null : $value;
            }
        }
        foreach (['postal_code', 'insee_code'] as $key) {
            if (isset($data[$key]) && is_string($data[$key])) {
                $data[$key] = strtoupper($data[$key]);
            }
        }

        $rules = [];
        foreach (RegionEntryForm::TEXTS as $column => $max) {
            $rules[$column] = ['nullable', 'string', "max:{$max}"];
        }
        $rules['street_number'][] = 'regex:/^\d{1,5}$/';
        $rules['postal_code'][] = 'regex:/^\d{5}$/';
        $rules['cedex'][] = 'regex:/^\d{1,5}$/';
        $rules['insee_code'][] = 'regex:/^(\d{5}|2[AB]\d{3})$/';
        foreach (RegionEntryForm::BOOLEANS as $column) {
            $rules[$column] = ['nullable', 'boolean'];
        }
        foreach (RegionEntryForm::YEARS as $column) {
            $rules[$column] = ['nullable', 'integer', 'between:1900,2100'];
        }
        $rules['france_travail_registered_on'] = ['nullable', 'date_format:Y-m-d'];
        foreach (RegionEntryForm::LISTS as $column => $list) {
            $current = $form->getAttribute($column);
            $rules[$column] = ['nullable', 'bail', 'uuid', Rule::exists('reference_items', 'id')->where('list', $list)->whereNull('deleted_at')
                ->where(fn ($q) => $q->where('is_active', true)->when($current !== null, fn ($q2) => $q2->orWhere('id', $current)))];
        }

        $values = Validator::make($data, array_intersect_key($rules, $data), [
            '*.max' => 'Valeur trop longue (:max caractères au plus).',
            '*.boolean' => 'Valeur invalide.',
            '*.integer' => 'Année sur 4 chiffres.',
            '*.between' => 'Année sur 4 chiffres.',
            '*.date_format' => 'Date invalide.',
            '*.uuid' => 'Valeur inconnue.',
            '*.exists' => 'Valeur inconnue.',
            'street_number.regex' => 'Numéro de voie : 5 chiffres au plus.',
            'postal_code.regex' => 'Code postal sur 5 chiffres.',
            'cedex.regex' => 'Cedex : 5 chiffres au plus.',
            'insee_code.regex' => 'Code INSEE sur 5 caractères.',
        ])->validate();

        if (array_intersect_key($values, array_flip(['postal_code', 'insee_code', 'city'])) !== []) {
            $postal = array_key_exists('postal_code', $values) ? $values['postal_code'] : $form->postal_code;
            $insee = array_key_exists('insee_code', $values) ? $values['insee_code'] : $form->insee_code;
            $city = array_key_exists('city', $values) ? $values['city'] : $form->city;
            if ($postal !== null && $insee !== null && $city !== null) {
                $name = self::matchName((string) $city, InseeCommunes::names((string) $postal, (string) $insee));
                if ($name === null) {
                    throw ValidationException::withMessages(['city' => self::CITY_MISMATCH]);
                }
                $values['city'] = $name;
            }
        }

        return $values;
    }

    /** @param array<string, mixed> $data */
    private static function savePrescriber(RegionEntryForm $form, array $data, User $by): void
    {
        $organisationId = Prescriptions::forEnrolments([$form->enrolment_id])[$form->enrolment_id]['prescriber_id'] ?? null;
        $codes = app(PrescriberCodes::class);
        if ($organisationId === null || $codes->forOrganisations([$organisationId]) !== []) {
            return; // no prescriber, or its code is set on its fiche already
        }
        try {
            $codes->save($organisationId, array_intersect_key($data, array_flip(['prescriber_type_id', 'department', 'region_key'])), $by);
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(collect($e->errors())->mapWithKeys(fn ($m, $k) => ["prescriber.{$k}" => $m])->all());
        }
    }

    /**
     * @param  RegionEnrolment  $enrolment
     * @return array<string, mixed>
     */
    private static function proposals(array $enrolment): array
    {
        $identity = app(Trainees::class)->identities([$enrolment['person_id']])[$enrolment['person_id']] ?? null;
        $items = self::items();
        $out = self::address($identity['address_line1'] ?? null, $identity['address_line2'] ?? null, $items);

        $postal = trim((string) ($identity['postal_code'] ?? ''));
        if (preg_match('/^\d{5}$/', $postal) === 1) {
            $out['postal_code'] = $postal;
            $communes = InseeCommunes::communesOf($postal);
            $city = self::matchName((string) ($identity['city'] ?? ''), array_column($communes, 'name'));
            $pool = $city === null ? $communes : array_values(array_filter($communes, fn ($c) => $c['name'] === $city));
            if (count(array_unique(array_column($pool, 'insee_code'))) === 1) {
                $out['insee_code'] = $pool[0]['insee_code'];
            }
            $names = array_values(array_unique(array_column($pool, 'name')));
            if (count($names) === 1 && ($city !== null || count($communes) === 1)) {
                $out['city'] = $names[0];
            }
        }

        $out['professional_situation_id'] = self::proposedFrom($items, 'region_professional_situation', $identity['professional_situation_id'] ?? null);
        $out['school_level_id'] = self::proposedFrom($items, 'region_school_level', $identity['education_level_id'] ?? null);
        $out['general_objective_id'] = CommitmentLot::query()->whereKey($enrolment['lot_id'])->value('region_general_objective_id');
        $out['public_category_id'] = self::byKey($items, 'region_public_category', RegionKeys::DEFAULT_PUBLIC_CATEGORY);

        $facts = EntryFacts::forEnrolments([$enrolment['enrolment_id']])[$enrolment['enrolment_id']] ?? null;
        if ($facts !== null) {
            $ft = trim((string) $facts['france_travail_id']);
            $out['france_travail_regional_id'] = $ft !== '' && mb_strlen($ft) <= 15 ? $ft : null;
            $out['boe_id'] = $facts['rqth'] ? self::byKey($items, 'region_boe', RegionKeys::BOE_YES) : null;
            // The situation at entry the candidate gave (info meeting, candidature page): same names here.
            foreach ($facts['situation'] as $key => $value) {
                if (in_array($key, self::SITUATION, true)) {
                    $out[$key] = $value;
                }
            }
        }

        return array_filter($out, fn ($v) => $v !== null);
    }

    /**
     * @param  Collection<int, ReferenceItem>  $items
     * @return array{street_number: ?string, street_extension_id: ?string, street_type_id: ?string, street_label: ?string, address_complement: ?string}
     */
    private static function address(?string $line1, ?string $line2, Collection $items): array
    {
        $labels = fn (string $list) => $items->where('list', $list)->mapWithKeys(fn (ReferenceItem $i) => [(string) $i->id => $i->label])->all();
        $split = AddressSplitter::split($line1, $line2, $labels('region_street_extension'), $labels('region_street_type'));
        foreach (['street_label' => 255, 'address_complement' => 255] as $key => $max) {
            $split[$key] = $split[$key] === null ? null : mb_substr($split[$key], 0, $max);
        }

        return $split;
    }

    /** @return Collection<int, ReferenceItem> active items of the Région lists, in one query */
    private static function items(): Collection
    {
        return ReferenceItem::query()->whereIn('list', array_values(array_unique([...array_values(RegionEntryForm::LISTS)])))
            ->where('is_active', true)->orderBy('position')->get(['id', 'list', 'label', 'meta']);
    }

    /** @param Collection<int, ReferenceItem> $items */
    private static function byKey(Collection $items, string $list, string $key): ?string
    {
        $item = $items->first(fn (ReferenceItem $i) => $i->list->value === $list && ($i->meta['region_key'] ?? null) === $key);

        return $item === null ? null : (string) $item->id;
    }

    /** @param Collection<int, ReferenceItem> $items */
    private static function proposedFrom(Collection $items, string $list, ?string $sourceId): ?string
    {
        if ($sourceId === null) {
            return null;
        }
        $item = $items->first(fn (ReferenceItem $i) => $i->list->value === $list && in_array($sourceId, (array) ($i->meta['proposed_from'] ?? []), true));

        return $item === null ? null : (string) $item->id;
    }

    /**
     * The name among $names equal to $city, case and accents ignored.
     *
     * @param  list<string>  $names
     */
    private static function matchName(string $city, array $names): ?string
    {
        $key = fn (string $v) => Str::upper(Str::ascii(trim(str_replace(['-', "'"], ' ', $v))));
        if (trim($city) === '') {
            return null;
        }
        foreach ($names as $name) {
            if ($key($name) === $key($city)) {
                return $name;
            }
        }

        return null;
    }
}
