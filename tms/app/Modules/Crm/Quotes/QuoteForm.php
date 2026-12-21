<?php

namespace App\Modules\Crm\Quotes;

use App\Exceptions\UserFacingHttpException;
use App\Modules\Catalogue\TrainingData;
use App\Modules\Catalogue\Trainings;
use App\Modules\Core\Companies\Company;
use App\Modules\Core\Companies\VatRegime;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Core\Users\User;
use App\Modules\Crm\Opportunities\Opportunity;
use App\Modules\Crm\Opportunities\OpportunityAccounts;
use App\Modules\Crm\Opportunities\OpportunityTrainings;
use App\Modules\Crm\People\Person;
use App\Modules\Crm\Public\QuoteSessions;
use App\Modules\Crm\Support\FormOptions;
use Carbon\CarbonImmutable;

/**
 * Props of the quote form: prefilled from the opportunity on creation
 * (default company, its validity, one line per training of the opportunity
 * at the price of its target), the stored draft on edit.
 */
final class QuoteForm
{
    public function __construct(private readonly Trainings $trainings, private readonly QuoteSessions $sessions) {}

    /**
     * @return array<string, mixed>
     */
    public function create(Opportunity $opportunity, User $viewer): array
    {
        $company = Company::query()->where('is_default', true)->first() ?? Company::query()->orderBy('name')->first()
            ?? throw new UserFacingHttpException(409, 'Aucune société émettrice : créez-en une dans Administration › Sociétés.');
        $today = CarbonImmutable::now(QuoteNumbering::TIMEZONE)->startOfDay();
        $individual = $opportunity->isIndividual();
        $rate = $company->vat_regime === VatRegime::Exempt ? '0.00' : QuoteTotals::DEFAULT_VAT_RATE;

        $lines = [];
        $missing = [];
        foreach (OpportunityTrainings::stored($opportunity) as $stored) {
            $training = $this->trainings->find($stored['training_id']);
            if ($training === null) {
                continue;
            }
            $price = self::price($training, $individual);
            if ($price === null) {
                $missing[] = $training->title;
            }
            $lines[] = [
                'training_id' => $training->id,
                'training_session_id' => null,
                'label' => $training->title,
                'description' => null,
                'session_start_on' => null,
                'session_end_on' => null,
                'module_hours' => [],
                'hidden_modules' => [],
                'quantity' => $stored['quantity'],
                'unit' => 'stagiaire',
                'unit_price' => $price,
                'discount_percent' => '0.00',
                'vat_rate' => $rate,
            ];
        }

        return [
            'quote' => [
                'id' => null,
                'number' => null,
                'company_id' => $company->id,
                'contact_person_id' => $this->defaultContact($opportunity),
                // A particulier is trained himself, unless changed.
                'beneficiaries' => $opportunity->person === null ? [] : [self::personOption($opportunity->person)],
                'funding_mode_id' => $opportunity->funding_mode_id,
                'issued_on' => $today->toDateString(),
                'valid_until' => $today->addDays($company->quote_validity_days)->toDateString(),
                'notes' => null,
                'lines' => $lines,
            ],
            'missing_prices' => $missing,
            'vat_exempt' => $company->vat_regime === VatRegime::Exempt,
            'vat_regime_changed' => false,
            ...$this->shared($opportunity, [], $viewer),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function edit(Quote $quote, Opportunity $opportunity, User $viewer): array
    {
        $lines = $quote->lines()->get();

        return [
            'quote' => [
                'id' => $quote->id,
                'number' => $quote->number,
                'company_id' => $quote->company_id,
                'contact_person_id' => $quote->contact_person_id,
                'beneficiaries' => $quote->beneficiaries->map(self::personOption(...))->values()->all(),
                'funding_mode_id' => $quote->funding_mode_id,
                'issued_on' => $quote->issued_on->toDateString(),
                'valid_until' => $quote->valid_until->toDateString(),
                'notes' => $quote->notes,
                'lines' => $lines->map(fn (QuoteLine $l) => [
                    'training_id' => $l->training_id,
                    'training_session_id' => $l->training_session_id,
                    'label' => $l->label,
                    'description' => $l->description,
                    'session_start_on' => $l->session_start_on?->toDateString(),
                    'session_end_on' => $l->session_end_on?->toDateString(),
                    'module_hours' => QuoteLineModules::hours($l->modules),
                    'hidden_modules' => QuoteLineModules::hidden($l->modules),
                    'quantity' => $l->quantity,
                    'unit' => $l->unit,
                    'unit_price' => $l->unit_price,
                    'discount_percent' => $l->discount_percent,
                    'vat_rate' => $l->vat_rate,
                ])->values()->all(),
            ],
            'missing_prices' => [],
            // A draft follows its company: the rates apply as it is now.
            'vat_exempt' => $quote->company?->vat_regime === VatRegime::Exempt,
            // Saved under the other regime: the user checks the rates (exempt → liable: lines at 0 %).
            'vat_regime_changed' => QuoteTransitions::vatRegimeChanged($quote),
            ...$this->shared($opportunity, $lines->pluck('training_id')->filter()->values()->all(), $viewer, $quote),
        ];
    }

    /**
     * @param  list<string>  $kept  trainings already on the quote (kept among the choices when inactive)
     * @return array<string, mixed>
     */
    private function shared(Opportunity $opportunity, array $kept, User $viewer, ?Quote $quote = null): array
    {
        $contacts = OpportunityAccounts::contactOptions($opportunity->organisation_id, $opportunity->person_id);
        if ($quote?->contact_person_id !== null && ! in_array($quote->contact_person_id, array_column($contacts, 'value'), true) && $quote->contact !== null) {
            $contacts[] = ['value' => $quote->contact->id, 'label' => $quote->contact->fullName()];
        }

        return [
            'opportunity' => [
                'id' => $opportunity->id,
                'title' => $opportunity->title,
                'account' => $opportunity->isIndividual()
                    ? ['type' => 'person', 'id' => $opportunity->person_id, 'name' => $opportunity->person?->fullName()]
                    : ['type' => 'organisation', 'id' => $opportunity->organisation_id, 'name' => $opportunity->organisation?->name],
            ],
            'options' => [
                'companies' => Company::query()->orderByDesc('is_default')->orderBy('name')->get()
                    ->map(fn (Company $c) => [
                        'value' => $c->id,
                        'label' => $c->name,
                        'vat_exempt' => $c->vat_regime === VatRegime::Exempt,
                        'validity_days' => $c->quote_validity_days,
                    ])->values()->all(),
                'contacts' => $contacts,
                'funding_modes' => FormOptions::reference(ReferenceList::FundingMode, $quote->funding_mode_id ?? $opportunity->funding_mode_id),
                'units' => QuoteLine::unitOptions(),
                'vat_rates' => array_map(fn (string $r) => ['value' => $r, 'label' => str_replace('.', ',', rtrim(rtrim($r, '0'), '.')).' %'], QuoteTotals::VAT_RATES),
                'training' => $this->trainingOptions($kept, $opportunity, $viewer, $quote),
            ],
        ];
    }

    /**
     * The particulier himself; for an entreprise, the first interlocuteur of
     * the opportunity still active there.
     */
    private function defaultContact(Opportunity $opportunity): ?string
    {
        if ($opportunity->person_id !== null) {
            return $opportunity->person_id;
        }
        $active = array_column(OpportunityAccounts::contactOptions($opportunity->organisation_id, null), 'value');
        $linked = $opportunity->contacts()->pluck('people.id')->all();

        return collect($linked)->first(fn (string $id) => in_array($id, $active, true));
    }

    /**
     * Active trainings (and the inactive ones the quote has), with their
     * price for the target of the opportunity, their certifications and their
     * modules (the catalogue duration is a hint of the form only, never printed),
     * and the sessions a line may be for (those the quote has included, whatever their state).
     *
     * @param  list<string>  $kept
     * @return list<array{value: string, label: string, title: string, das_id: string, unit_price: ?string, is_active: bool, certifications: list<string>, modules: list<array{id: string, title: string, duration_hours: ?string}>, sessions: list<array{value: string, label: string, starts_on: string, ends_on: string, planned: bool}>}>
     */
    private function trainingOptions(array $kept, Opportunity $opportunity, User $viewer, ?Quote $quote): array
    {
        $individual = $opportunity->isIndividual();
        $all = $this->trainings->options();
        $ids = array_map(fn (TrainingData $t) => $t->id, $all);
        foreach (array_unique($kept) as $id) {
            $training = in_array($id, $ids, true) ? null : $this->trainings->find($id);
            if ($training !== null) {
                $all[] = $training;
            }
        }

        $ids = array_map(fn (TrainingData $t) => $t->id, $all);
        $modules = $this->trainings->moduleSummaries($ids);
        $certifications = $this->trainings->certifications($ids);
        $sessions = $this->sessions->offered($ids, $opportunity->organisation_id, $viewer);
        foreach ($quote === null ? [] : $this->sessions->many($quote->lines()->whereNotNull('training_session_id')->pluck('training_session_id')->all()) as $row) {
            if (! in_array($row['id'], array_column($sessions[$row['training_id']] ?? [], 'id'), true)) {
                $sessions[$row['training_id']][] = $row;
            }
        }

        return array_map(fn (TrainingData $t) => [
            'value' => $t->id,
            'label' => ($t->code === null ? $t->title : "{$t->title} ({$t->code})").($t->is_active ? '' : ' (inactive)'),
            'title' => $t->title,
            'das_id' => $t->das_id,
            'unit_price' => self::price($t, $individual),
            'is_active' => $t->is_active,
            'certifications' => $certifications[$t->id] ?? [],
            'modules' => $modules[$t->id] ?? [],
            'sessions' => array_map(fn (array $s) => ['value' => $s['id'], 'label' => $s['label'], 'starts_on' => $s['starts_on'], 'ends_on' => $s['ends_on'], 'planned' => $s['planned']], $sessions[$t->id] ?? []),
        ], $all);
    }

    /** @return array{value: string, label: string} */
    private static function personOption(Person $person): array
    {
        return ['value' => $person->id, 'label' => $person->fullName()];
    }

    private static function price(TrainingData $training, bool $individual): ?string
    {
        $cents = $individual ? $training->price_individual_cents : $training->price_company_cents;

        return $cents === null ? null : QuoteTotals::decimal($cents);
    }
}
