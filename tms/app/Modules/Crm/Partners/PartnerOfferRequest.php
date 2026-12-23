<?php

namespace App\Modules\Crm\Partners;

use App\Modules\Catalogue\Trainings;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Core\Tenancy\TenantContext;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** A partner offer: amounts typed in euros, the share as an amount per unit or a rate. */
class PartnerOfferRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $tenant = app(TenantContext::class)->id();
        $reference = fn (ReferenceList $list) => Rule::exists('reference_items', 'id')->where('tenant_id', $tenant)->where('list', $list->value)->whereNull('deleted_at');
        $money = function (string $attribute, mixed $value, Closure $fail): void {
            if ($value !== null && $value !== '' && ! PartnerAmounts::isNumber($value)) {
                $fail('Saisissez un montant, par exemple 1 800,00.');
            }
        };

        return [
            'organisation_id' => ['required', 'uuid', function (string $a, mixed $value, Closure $fail): void {
                if (! is_string($value) || ! PartnerRoles::isPartner($value)) {
                    $fail('Choisissez une entreprise ayant le rôle Sous-traitant ou Revendeur.');
                }
            }],
            'direction' => ['required', Rule::in([PartnerOffer::SUBCONTRACTING, PartnerOffer::RESALE])],
            'invoiced_by' => ['nullable', Rule::in([PartnerOffer::US, PartnerOffer::PARTNER])],
            'label' => ['required', 'string', 'max:200'],
            'training_id' => ['nullable', 'uuid', function (string $a, mixed $value, Closure $fail): void {
                if (is_string($value) && app(Trainings::class)->find($value) === null) {
                    $fail('Choisissez une formation du catalogue.');
                }
            }],
            'das_id' => ['nullable', 'uuid', $reference(ReferenceList::Das)],
            'unit_id' => ['required', 'uuid', $reference(ReferenceList::PartnerUnit)],
            'unit_price' => ['required', $money],
            'share_mode' => ['required', Rule::in([PartnerOffer::AMOUNT, PartnerOffer::PERCENT])],
            'share_amount' => ['nullable', 'required_if:share_mode,amount', $money],
            'share_rate' => ['nullable', 'required_if:share_mode,percent', function (string $a, mixed $value, Closure $fail): void {
                $bp = PartnerAmounts::basisPoints($value);
                if ($this->input('share_mode') === PartnerOffer::PERCENT && ($bp === null || $bp > 10000)) {
                    $fail('Saisissez un pourcentage entre 0 et 100.');
                }
            }],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'organisation_id.required' => 'Choisissez le partenaire.',
            'label.required' => 'Le nom de la formation est obligatoire.',
            'unit_id.required' => "Choisissez l'unité du prix.",
            'unit_price.required' => 'Le prix de vente est obligatoire.',
            'share_amount.required_if' => 'Saisissez la part du partenaire.',
            'share_rate.required_if' => 'Saisissez le pourcentage du partenaire.',
        ];
    }

    /** @return array<string, mixed> attributes of PartnerOffer */
    public function offerAttributes(): array
    {
        $amount = $this->input('share_mode') === PartnerOffer::AMOUNT;
        $direction = (string) $this->input('direction');

        return [
            'organisation_id' => $this->input('organisation_id'),
            'direction' => $direction,
            'invoiced_by' => $direction === PartnerOffer::RESALE ? ($this->input('invoiced_by') ?? PartnerOffer::US) : PartnerOffer::US,
            'label' => trim((string) $this->input('label')),
            'training_id' => $this->input('training_id') ?: null,
            'das_id' => $this->input('das_id') ?: null,
            'unit_id' => $this->input('unit_id'),
            'unit_price_cents' => PartnerAmounts::cents($this->input('unit_price')),
            'share_mode' => $amount ? PartnerOffer::AMOUNT : PartnerOffer::PERCENT,
            'share_amount_cents' => $amount ? PartnerAmounts::cents($this->input('share_amount')) : null,
            'share_rate_bp' => $amount ? null : PartnerAmounts::basisPoints($this->input('share_rate')),
            'notes' => $this->input('notes') ?: null,
        ];
    }
}
