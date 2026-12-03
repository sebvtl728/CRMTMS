<?php

namespace App\Modules\Finance\Funders;

use App\Modules\Core\Users\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Reads and writes the billing rules of the funders (spec 2026-11-30 § 2.2):
 * a row is created at the first change; without one, the defaults apply
 * (pays directly, no Chorus Pro, the company's payment terms).
 */
final class FunderProfiles
{
    /** The fields of the form, in their order. */
    public const FIELDS = [
        'pays_directly', 'chorus_pro', 'chorus_siret', 'chorus_service_code', 'payment_terms_days',
        'required_documents', 'billing_contact_name', 'billing_contact_email', 'billing_contact_phone', 'notes',
    ];

    /**
     * The rules of these fiches keyed by fiche id (one query).
     *
     * @param  list<string>|null  $organisationIds  null: every row
     * @return array<string, FunderProfile>
     */
    public static function for(?array $organisationIds): array
    {
        if ($organisationIds !== null) {
            $organisationIds = array_values(array_unique(array_filter($organisationIds, fn (string $id) => Str::isUuid($id))));
            if ($organisationIds === []) {
                return [];
            }
        }

        return FunderProfile::query()
            ->when($organisationIds !== null, fn ($q) => $q->whereIn('organisation_id', $organisationIds))
            ->get()->keyBy('organisation_id')->all();
    }

    public static function of(string $organisationId): ?FunderProfile
    {
        return self::for([$organisationId])[$organisationId] ?? null;
    }

    /**
     * What a new funding takes from its funder (Sessions\Public\FunderDefaults).
     *
     * @param  list<string>|null  $organisationIds
     * @return array<string, array{pays_directly: bool}>
     */
    public static function fundingDefaults(?array $organisationIds): array
    {
        return array_map(fn (FunderProfile $p) => ['pays_directly' => $p->pays_directly], self::for($organisationIds));
    }

    /**
     * The rules shown in the form: the row, or the defaults without one.
     *
     * @return array<string, mixed>
     */
    public static function form(?FunderProfile $profile): array
    {
        $profile ??= new FunderProfile;
        $values = [];
        foreach (self::FIELDS as $field) {
            $values[$field] = $profile->{$field};
        }

        return $values;
    }

    /**
     * Saves the rules of the fiche (created at the first change).
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    public function save(string $organisationId, array $data, User $by): FunderProfile
    {
        $valid = self::validated($data);

        return DB::transaction(function () use ($organisationId, $valid, $by): FunderProfile {
            $profile = FunderProfile::query()->where('organisation_id', $organisationId)->lockForUpdate()->first()
                ?? new FunderProfile(['organisation_id' => $organisationId, 'created_by' => $by->id]);
            $profile->fill([...$valid, 'updated_by' => $by->id])->save();

            return $profile;
        });
    }

    /**
     * The initial rules of a funder of the catalogue, only when it has none
     * yet (the organisme's own rules are never overwritten).
     *
     * @param  array<string, mixed>  $rules
     */
    public function initial(string $organisationId, array $rules, User $by): void
    {
        if (FunderProfile::query()->where('organisation_id', $organisationId)->exists()) {
            return;
        }
        FunderProfile::query()->create([...$rules, 'organisation_id' => $organisationId, 'created_by' => $by->id, 'updated_by' => $by->id]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    private static function validated(array $data): array
    {
        $trimmed = [];
        foreach (self::FIELDS as $field) {
            $value = $data[$field] ?? null;
            $trimmed[$field] = is_string($value) ? (trim($value) === '' ? null : trim($value)) : $value;
        }
        if (is_string($trimmed['chorus_siret'])) {
            $trimmed['chorus_siret'] = preg_replace('/\s+/', '', $trimmed['chorus_siret']);
        }

        $valid = Validator::make($trimmed, [
            'pays_directly' => ['required', 'boolean'],
            'chorus_pro' => ['required', 'boolean'],
            'chorus_siret' => ['nullable', 'regex:/^\d{14}$/'],
            'chorus_service_code' => ['nullable', 'string', 'max:60'],
            'payment_terms_days' => ['nullable', 'integer', 'between:0,120'],
            'required_documents' => ['nullable', 'string', 'max:2000'],
            'billing_contact_name' => ['nullable', 'string', 'max:200'],
            'billing_contact_email' => ['nullable', 'email', 'max:255'],
            'billing_contact_phone' => ['nullable', 'string', 'max:30'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ], [
            'pays_directly.required' => 'Indiquez si le financeur paie directement l\'organisme.',
            'chorus_siret.regex' => 'Le SIRET compte 14 chiffres.',
            'chorus_service_code.max' => 'Le code service ne peut pas dépasser 60 caractères.',
            'payment_terms_days.integer' => 'Indiquez un nombre de jours entre 0 et 120.',
            'payment_terms_days.between' => 'Indiquez un nombre de jours entre 0 et 120.',
            'required_documents.max' => 'Les pièces à joindre ne peuvent pas dépasser 2 000 caractères.',
            'billing_contact_name.max' => 'Le nom du contact ne peut pas dépasser 200 caractères.',
            'billing_contact_email.email' => 'Indiquez une adresse e-mail valide.',
            'billing_contact_phone.max' => 'Le téléphone ne peut pas dépasser 30 caractères.',
            'notes.max' => 'Les notes ne peuvent pas dépasser 2 000 caractères.',
        ])->validate();

        $valid['pays_directly'] = (bool) $valid['pays_directly'];
        $valid['chorus_pro'] = (bool) $valid['chorus_pro'];
        $valid['payment_terms_days'] = $valid['payment_terms_days'] === null ? null : (int) $valid['payment_terms_days'];

        return $valid;
    }
}
