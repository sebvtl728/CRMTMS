<?php

namespace App\Modules\Admissions\ApiReceptions;

use App\Modules\Crm\Public\Trainees;
use Illuminate\Support\Facades\Validator;

/**
 * The identity of a received person: French API names → our fields,
 * checks with French messages. Unknown fields are ignored.
 */
final class ReceptionPayload
{
    /** API name → field kept in ApiReception::data. */
    public const MAP = [
        'civilite' => 'civility', 'prenom' => 'first_name', 'nom' => 'last_name', 'email' => 'email',
        'telephone' => 'mobile', 'date_naissance' => 'birth_date', 'adresse' => 'address_line1',
        'code_postal' => 'postal_code', 'ville' => 'city', 'message' => 'message',
    ];

    private const CIVILITIES = ['mme' => 'Mme', 'madame' => 'Mme', 'm.' => 'M.', 'm' => 'M.', 'monsieur' => 'M.'];

    /**
     * The errors of $row, keyed by $prefix + API name (« stagiaires.1.nom »).
     *
     * @param  array<string, mixed>  $row
     * @return array<string, string>
     */
    public static function errors(array $row, string $prefix = ''): array
    {
        $data = self::clean($row);
        $validator = Validator::make($data, [
            'civilite' => ['nullable', 'in:Mme,M.'],
            'prenom' => ['required', 'string', 'max:100'],
            'nom' => ['required', 'string', 'max:100'],
            'email' => ['nullable', 'required_without:telephone', 'email', 'max:254'],
            'telephone' => ['nullable', 'string', 'max:30'],
            'date_naissance' => ['nullable', 'date_format:Y-m-d', 'before:today', 'after:1900-01-01'],
            'adresse' => ['nullable', 'string', 'max:255'],
            'code_postal' => ['nullable', 'string', 'max:10'],
            'ville' => ['nullable', 'string', 'max:100'],
            'message' => ['nullable', 'string', 'max:5000'],
            'reference' => ['nullable', 'string', 'max:100'],
        ], [
            'civilite.in' => 'La civilité est « Mme » ou « M. ».',
            'prenom.required' => 'Le prénom est obligatoire.',
            'nom.required' => 'Le nom est obligatoire.',
            'email.required_without' => 'Indiquez un e-mail ou un téléphone.',
            'email.email' => "L'e-mail n'est pas valide.",
            'date_naissance.*' => 'La date de naissance est au format AAAA-MM-JJ, dans le passé.',
            '*.max' => 'Ce champ est trop long (:max caractères au plus).',
            '*.string' => 'Ce champ doit être un texte.',
        ]);
        $errors = [];
        foreach ($validator->errors()->messages() as $key => $messages) {
            $errors[$prefix.$key] = $messages[0];
        }

        return $errors;
    }

    /**
     * The fields kept for $row (checked first by errors()), normalised as a
     * CRM person is.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, string|null>
     */
    public static function person(array $row): array
    {
        $data = self::clean($row);
        $out = [];
        foreach (self::MAP as $api => $field) {
            $out[$field] = $data[$api] ?? null;
        }
        $message = $out['message'];
        unset($out['message']);

        return [...Trainees::normalise($out), 'message' => $message];
    }

    /**
     * The row's reference, if any.
     *
     * @param  array<string, mixed>  $row
     */
    public static function reference(array $row): ?string
    {
        return self::clean($row)['reference'] ?? null;
    }

    /**
     * Scalars as trimmed strings, empty → absent, civility recognised.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private static function clean(array $row): array
    {
        $out = [];
        foreach ([...array_keys(self::MAP), 'reference'] as $key) {
            $value = $row[$key] ?? null;
            if (is_int($value) || is_float($value)) {
                $value = (string) $value;
            }
            if (is_string($value)) {
                $value = trim($value);
                if ($value === '') {
                    continue;
                }
            }
            if ($value !== null) {
                $out[$key] = $value;
            }
        }
        if (is_string($out['civilite'] ?? null)) {
            $out['civilite'] = self::CIVILITIES[mb_strtolower($out['civilite'])] ?? $out['civilite'];
        }

        return $out;
    }
}
