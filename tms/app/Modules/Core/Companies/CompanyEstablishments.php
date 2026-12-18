<?php

namespace App\Modules\Core\Companies;

use App\Rules\Siret;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * The establishments of a company: list, save, delete, and the issuer of an
 * invoice found by its SIRET (an establishment, or the company itself as
 * the head office).
 */
final class CompanyEstablishments
{
    public const HEAD_OFFICE = 'Siège';

    /**
     * @return list<array{id: string, label: string, siret: string, address_line1: ?string, address_postal_code: ?string, address_city: ?string, uai: ?string}>
     */
    public static function list(string $companyId): array
    {
        return CompanyEstablishment::query()->where('company_id', $companyId)->orderBy('label')->get()
            ->map(fn (CompanyEstablishment $e) => [
                'id' => $e->id,
                'label' => $e->label,
                'siret' => $e->siret,
                'address_line1' => $e->address_line1,
                'address_postal_code' => $e->address_postal_code,
                'address_city' => $e->address_city,
                'uai' => $e->uai,
            ])->values()->all();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function save(Company $company, array $data, ?CompanyEstablishment $current = null): CompanyEstablishment
    {
        $data = array_map(fn ($v) => is_string($v) ? (trim($v) === '' ? null : trim($v)) : $v, $data);
        if (is_string($data['siret'] ?? null)) {
            $data['siret'] = preg_replace('/\s+/', '', $data['siret']);
        }
        $values = Validator::make($data, [
            'label' => ['required', 'string', 'max:120'],
            'siret' => ['required', 'string', function (string $a, mixed $v, \Closure $fail): void {
                if (! is_string($v) || ! Siret::isValid($v)) {
                    $fail('Indiquez un SIRET valide (14 chiffres).');
                }
            }, Rule::unique('company_establishments', 'siret')->ignore($current?->id)],
            'address_line1' => ['nullable', 'string', 'max:255'],
            'address_postal_code' => ['nullable', 'string', 'max:10'],
            'address_city' => ['nullable', 'string', 'max:120'],
            'uai' => ['nullable', 'string', 'regex:/^\d{7}[A-Z]$/'],
        ], [
            'label.required' => 'Donnez un nom à l\'établissement.',
            'label.max' => 'Le nom ne peut pas dépasser 120 caractères.',
            'siret.required' => 'Indiquez un SIRET valide (14 chiffres).',
            'siret.unique' => 'Ce SIRET est déjà celui d\'un établissement.',
            'uai.regex' => 'Le numéro UAI compte 7 chiffres et une lettre.',
        ])->validate();

        $e = $current ?? new CompanyEstablishment(['company_id' => $company->id]);
        $e->fill([
            'label' => $values['label'],
            'siret' => $values['siret'],
            'address_line1' => $values['address_line1'] ?? null,
            'address_postal_code' => $values['address_postal_code'] ?? null,
            'address_city' => $values['address_city'] ?? null,
            'uai' => $values['uai'] ?? null,
        ])->save();

        return $e;
    }

    public function delete(CompanyEstablishment $e): void
    {
        $e->delete();
    }

    /**
     * The issuer of an invoice whose SIRET is $siret: an establishment of the
     * company, or the company itself (« Siège »); null when unknown.
     *
     * @return array{label: string, siret: string, address: ?string}|null
     */
    public static function issuer(string $companyId, string $siret): ?array
    {
        $e = CompanyEstablishment::query()->where('company_id', $companyId)->where('siret', $siret)->first();
        if ($e !== null) {
            return ['label' => $e->label, 'siret' => $e->siret, 'address' => self::address($e->address_line1, $e->address_postal_code, $e->address_city)];
        }
        $company = Company::query()->find($companyId);
        if ($company !== null && $company->siret === $siret) {
            return ['label' => self::HEAD_OFFICE, 'siret' => $siret, 'address' => self::address($company->address_line1, $company->address_postal_code, $company->address_city)];
        }

        return null;
    }

    private static function address(?string $line, ?string $postal, ?string $city): ?string
    {
        $text = trim(implode(' ', array_filter([$line, trim(($postal ?? '').' '.($city ?? ''))])));

        return $text === '' ? null : $text;
    }
}
