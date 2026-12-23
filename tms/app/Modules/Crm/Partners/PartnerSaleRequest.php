<?php

namespace App\Modules\Crm\Partners;

use App\Modules\Core\References\ReferenceList;
use App\Modules\Core\Tenancy\TenantContext;
use Brick\Math\BigDecimal;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * A partner sale: the offer gives the values the form leaves empty (price,
 * share, DAS, invoiced by); amounts typed in euros.
 */
class PartnerSaleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $tenant = app(TenantContext::class)->id();
        $number = function (string $attribute, mixed $value, Closure $fail): void {
            if ($value !== null && $value !== '' && ! PartnerAmounts::isNumber($value)) {
                $fail('Saisissez un nombre, par exemple 1 800,00.');
            }
        };

        return [
            'partner_offer_id' => ['required', 'uuid', Rule::exists('partner_offers', 'id')->where('tenant_id', $tenant)->whereNull('deleted_at')
                ->when(! $this->route('partnerSale'), fn ($rule) => $rule->whereNull('archived_at'))],
            'organisation_id' => ['nullable', 'uuid', Rule::exists('organisations', 'id')->where('tenant_id', $tenant)->whereNull('deleted_at')],
            'person_id' => ['nullable', 'uuid', 'prohibits:organisation_id', Rule::exists('people', 'id')->where('tenant_id', $tenant)->whereNull('deleted_at')],
            'quote_id' => ['nullable', 'uuid', Rule::exists('quotes', 'id')->where('tenant_id', $tenant)->whereNull('deleted_at')],
            'performed_on' => ['required', 'date_format:Y-m-d'],
            'quantity' => ['required', $number],
            'unit_price' => ['nullable', $number],
            'share_mode' => ['nullable', Rule::in([PartnerOffer::AMOUNT, PartnerOffer::PERCENT])],
            'share_amount' => ['nullable', $number],
            'share_rate' => ['nullable', $number],
            'fees' => ['nullable', $number],
            'invoiced_by' => ['nullable', Rule::in([PartnerOffer::US, PartnerOffer::PARTNER])],
            'das_id' => ['nullable', 'uuid', Rule::exists('reference_items', 'id')->where('tenant_id', $tenant)->where('list', ReferenceList::Das->value)->whereNull('deleted_at')],
            'notes' => ['nullable', 'string', 'max:2000'],
            'responsible_user_id' => ['nullable', 'uuid'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'partner_offer_id.required' => 'Choisissez la formation partenaire.',
            'performed_on.required' => 'La date de la formation est obligatoire.',
            'quantity.required' => 'La quantité est obligatoire.',
            'person_id.prohibits' => 'Choisissez une entreprise ou un particulier, pas les deux.',
        ];
    }

    /** @return list<Closure(Validator): void> */
    public function after(): array
    {
        return [function (Validator $v): void {
            if ($v->errors()->isNotEmpty()) {
                return;
            }
            $offer = $this->offer();
            if ($offer->direction === PartnerOffer::SUBCONTRACTING && ! $this->filled('organisation_id') && ! $this->filled('person_id')) {
                $v->errors()->add('organisation_id', 'Choisissez le client de la formation sous-traitée.');
            }
            $quantity = PartnerAmounts::cents($this->input('quantity')) ?? 0;
            if ($quantity <= 0 || $quantity >= 10_000_000_000) {
                $v->errors()->add('quantity', 'Saisissez une quantité supérieure à 0 et inférieure à 100 000 000.');
            }
            $mode = $this->input('share_mode') ?? $offer->share_mode;
            if ($mode === PartnerOffer::PERCENT && $this->filled('share_rate') && (PartnerAmounts::basisPoints($this->input('share_rate')) ?? 0) > 10000) {
                $v->errors()->add('share_rate', 'Saisissez un pourcentage entre 0 et 100.');
            }
        }];
    }

    public function offer(): PartnerOffer
    {
        return PartnerOffer::query()->findOrFail($this->input('partner_offer_id'));
    }

    /** @return array<string, mixed> attributes of PartnerSale */
    public function saleAttributes(): array
    {
        $offer = $this->offer();
        $mode = $this->input('share_mode') ?? $offer->share_mode;
        $sameMode = $mode === $offer->share_mode;
        $invoicedBy = $offer->direction === PartnerOffer::RESALE ? ($this->input('invoiced_by') ?? $offer->invoiced_by) : PartnerOffer::US;

        return [
            'partner_offer_id' => $offer->id,
            'direction' => $offer->direction,
            'invoiced_by' => $invoicedBy,
            'organisation_id' => $this->input('person_id') ? null : ($this->input('organisation_id') ?: null),
            'person_id' => $this->input('person_id') ?: null,
            'quote_id' => $this->input('quote_id') ?: null,
            'performed_on' => $this->input('performed_on'),
            'das_id' => $this->has('das_id') ? ($this->input('das_id') ?: null) : $offer->das_id,
            'quantity' => (string) BigDecimal::ofUnscaledValue(PartnerAmounts::cents($this->input('quantity')) ?? 0, 2),
            'unit_price_cents' => PartnerAmounts::cents($this->input('unit_price')) ?? $offer->unit_price_cents,
            'share_mode' => $mode,
            'share_amount_cents' => $mode === PartnerOffer::AMOUNT ? (PartnerAmounts::cents($this->input('share_amount')) ?? ($sameMode ? $offer->share_amount_cents : 0)) : null,
            'share_rate_bp' => $mode === PartnerOffer::PERCENT ? (PartnerAmounts::basisPoints($this->input('share_rate')) ?? ($sameMode ? $offer->share_rate_bp : 0)) : null,
            'fees_cents' => PartnerAmounts::cents($this->input('fees')) ?? 0,
            'notes' => $this->input('notes') ?: null,
        ];
    }
}
