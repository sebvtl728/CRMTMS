<?php

namespace App\Modules\Crm\Quotes;

use App\Modules\Catalogue\Trainings;
use App\Modules\Core\Companies\Company;
use App\Modules\Core\Companies\VatRegime;
use App\Modules\Crm\Opportunities\Opportunity;
use App\Modules\Crm\Opportunities\OpportunityAccounts;
use App\Modules\Crm\Public\OpportunityKinds;
use App\Modules\Crm\Public\QuoteSessions;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

/**
 * Writes a draft quote: its number (at creation, in the same transaction),
 * its lines and its totals (QuoteTotals) together. The account is copied
 * from the opportunity; the VAT regime follows the company while the quote
 * is a draft (frozen when it is sent).
 *
 * Lines are normalised and validated (QuoteRequest): decimal strings with
 * two decimals at most, a unit of QuoteLine::UNITS, a rate of
 * QuoteTotals::VAT_RATES. A training line stores every module of its
 * training (titles read from the catalogue at each write) with the hours
 * typed for the quote (QuoteLineModules), never the catalogue durations,
 * and the choice of those not printed. A line for a session takes its dates.
 *
 * @phpstan-type LineData array{training_id: ?string, das_id?: ?string, training_session_id?: ?string, label: string, description: ?string, session_start_on?: ?string, session_end_on?: ?string, module_hours?: array<string, ?string>, hidden_modules?: list<string>, quantity: string, unit: string, unit_price: string, discount_percent: string, vat_rate: string}
 * @phpstan-type QuoteData array{contact_person_id: ?string, beneficiary_ids?: list<string>, funding_mode_id?: ?string, issued_on: string, valid_until: string, notes: ?string, lines: list<LineData>}
 */
final class QuoteWriter
{
    public const NO_QUOTE_FOR_KIND = 'Un appel d\'offres n\'a pas de devis : déposez le BPU dans ses pièces.';

    public function __construct(
        private readonly QuoteNumbering $numbering,
        private readonly Trainings $trainings,
        private readonly QuoteSessions $sessions,
    ) {}

    /**
     * @param  QuoteData  $data
     */
    public function create(Opportunity $opportunity, Company $company, array $data): Quote
    {
        if ($opportunity->kind !== OpportunityKinds::STANDARD) {
            throw ValidationException::withMessages(['opportunity_id' => self::NO_QUOTE_FOR_KIND]);
        }
        try {
            return DB::transaction(function () use ($opportunity, $company, $data): Quote {
                $quote = new Quote([
                    'company_id' => $company->id,
                    'opportunity_id' => $opportunity->id,
                    'organisation_id' => $opportunity->organisation_id,
                    'person_id' => $opportunity->person_id,
                ]);
                $quote->number = $this->numbering->next($company, CarbonImmutable::now());
                $quote->status = QuoteStatus::Draft;
                $quote->setRelation('company', $company);

                return $this->write($quote, $data);
            });
        } catch (UniqueConstraintViolationException $e) {
            if (! str_contains($e->getMessage(), 'quotes_tenant_id_number_unique')) {
                throw $e;
            }

            // Defensive: the sequence is per prefix, so only numbers given
            // outside it (data fixed by hand…) can collide.
            throw ValidationException::withMessages(['company_id' => 'Le numéro de devis attribué existe déjà. Vérifiez la numérotation de la société (Administration › Sociétés) puis réessayez.']);
        }
    }

    /**
     * @param  QuoteData  $data
     */
    public function update(Quote $quote, array $data): Quote
    {
        return DB::transaction(fn (): Quote => $this->write($quote, $data));
    }

    /**
     * A new draft with the content of $source: new number, issued today,
     * valid for the company's usual duration. What is no longer allowed is
     * not carried over silently: a recipient who is no longer an active
     * interlocuteur is dropped, and a line whose training is now inactive
     * stays as a free line (label, price and DAS kept, link to the training
     * removed: it cannot be added to a new quote). A session cancelled or in
     * the trash since is dropped with its dates.
     */
    public function duplicate(Quote $source, Opportunity $opportunity): Quote
    {
        $company = $source->company;
        if ($company === null || $company->trashed()) {
            $company = Company::query()->where('is_default', true)->firstOrFail();
        }
        $today = CarbonImmutable::now(QuoteNumbering::TIMEZONE)->startOfDay();
        $contacts = array_column(OpportunityAccounts::contactOptions($opportunity->organisation_id, $opportunity->person_id), 'value');
        $lines = $source->lines()->get();
        $sessions = $this->sessions->many($lines->pluck('training_session_id')->filter()->values()->all());

        return $this->create($opportunity, $company, [
            'contact_person_id' => in_array($source->contact_person_id, $contacts, true) ? $source->contact_person_id : null,
            'issued_on' => $today->toDateString(),
            'valid_until' => $today->addDays($company->quote_validity_days)->toDateString(),
            'beneficiary_ids' => $source->beneficiaries()->whereNull('people.deleted_at')->pluck('people.id')->all(),
            'funding_mode_id' => $source->funding_mode_id,
            'notes' => $source->notes,
            'lines' => $lines->map(function (QuoteLine $l) use ($sessions): array {
                $active = $l->training_id !== null && $this->trainings->find($l->training_id)?->is_active === true;
                $dropped = $l->training_session_id !== null && ($sessions[$l->training_session_id]['available'] ?? false) === false;

                return [
                    'training_id' => $active ? $l->training_id : null,
                    'training_session_id' => $active && ! $dropped ? $l->training_session_id : null,
                    'das_id' => $l->das_id,
                    'label' => $l->label,
                    'description' => $l->description,
                    'session_start_on' => $dropped ? null : $l->session_start_on?->toDateString(),
                    'session_end_on' => $dropped ? null : $l->session_end_on?->toDateString(),
                    'module_hours' => QuoteLineModules::hours($l->modules),
                    'hidden_modules' => QuoteLineModules::hidden($l->modules),
                    'quantity' => $l->quantity,
                    'unit' => $l->unit,
                    'unit_price' => $l->unit_price,
                    'discount_percent' => $l->discount_percent,
                    'vat_rate' => $l->vat_rate,
                ];
            })->values()->all(),
        ]);
    }

    /**
     * The people trained, in this order.
     *
     * @param  list<string>  $personIds
     */
    public function setBeneficiaries(Quote $quote, array $personIds): void
    {
        $rows = [];
        foreach (array_values(array_unique($personIds)) as $position => $id) {
            $rows[$id] = ['tenant_id' => $quote->tenant_id, 'position' => $position];
        }
        $quote->beneficiaries()->sync($rows);
        $quote->unsetRelation('beneficiaries');
    }

    /**
     * @param  QuoteData  $data
     */
    private function write(Quote $quote, array $data): Quote
    {
        if (! $quote->isDraft()) {
            throw new LogicException('Seul un brouillon de devis se modifie.');
        }
        $company = $quote->company;
        $exempt = $company !== null && $company->vat_regime === VatRegime::Exempt;
        $lines = array_map(fn (array $l) => [...$l, 'vat_rate' => $exempt ? '0.00' : $l['vat_rate']], $data['lines']);

        $totals = QuoteTotals::compute(array_map(
            fn (array $l) => new LineInput($l['quantity'], $l['unit_price'], $l['discount_percent'], $l['vat_rate']),
            $lines,
        ), $exempt);
        if (! $totals->fits()) {
            throw ValidationException::withMessages(['lines' => 'Le total du devis est trop élevé.']);
        }

        if (array_key_exists('funding_mode_id', $data)) {
            $quote->funding_mode_id = $data['funding_mode_id'];
        }
        $quote->fill([
            'contact_person_id' => $data['contact_person_id'],
            'issued_on' => $data['issued_on'],
            'valid_until' => $data['valid_until'],
            'notes' => $data['notes'],
        ]);
        $quote->forceFill([
            'vat_exempt' => $exempt,
            'total_ht' => QuoteTotals::decimal($totals->ht),
            'total_vat' => QuoteTotals::decimal($totals->vat),
            'total_ttc' => QuoteTotals::decimal($totals->ttc),
        ])->save();

        if (array_key_exists('beneficiary_ids', $data)) {
            $this->setBeneficiaries($quote, $data['beneficiary_ids']);
        }

        $modules = $this->trainings->moduleSummaries(array_values(array_filter(array_column($lines, 'training_id'))));
        $sessions = $this->sessions->many(array_values(array_filter(array_column($lines, 'training_session_id'))));
        $existing = $quote->lines()->get()->values();
        foreach ($lines as $position => $data) {
            $line = $existing->get($position) ?? new QuoteLine(['quote_id' => $quote->id]);
            $session = $data['training_id'] === null ? null : ($sessions[$data['training_session_id'] ?? ''] ?? null);
            $line->fill([
                'position' => $position,
                'training_id' => $data['training_id'],
                'training_session_id' => $session['id'] ?? null,
                // The training's DAS; a free line keeps the DAS it is given (duplicate).
                'das_id' => $data['training_id'] === null ? ($data['das_id'] ?? null) : $this->trainings->find($data['training_id'])?->das_id,
                'label' => $data['label'],
                'description' => $data['description'],
                'session_start_on' => $session['starts_on'] ?? $data['session_start_on'] ?? null,
                'session_end_on' => $session['ends_on'] ?? $data['session_end_on'] ?? null,
                'modules' => $data['training_id'] === null ? null : QuoteLineModules::freeze($modules[$data['training_id']] ?? [], $data['module_hours'] ?? [], $data['hidden_modules'] ?? []),
                'quantity' => $data['quantity'],
                'unit' => $data['unit'],
                'unit_price' => $data['unit_price'],
                'discount_percent' => $data['discount_percent'],
                'vat_rate' => $data['vat_rate'],
                'total_ht' => QuoteTotals::decimal($totals->lines[$position]),
            ])->save();
        }
        $existing->slice(count($lines))->each(fn (QuoteLine $l) => $l->delete());

        return $quote->unsetRelation('lines');
    }
}
