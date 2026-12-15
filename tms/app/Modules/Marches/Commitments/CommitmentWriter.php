<?php

namespace App\Modules\Marches\Commitments;

use App\Exceptions\UserFacingHttpException;
use App\Modules\Catalogue\Trainings;
use App\Modules\Core\References\ReferenceItem;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Core\Tenancy\TenantContext;
use App\Modules\Core\Users\User;
use App\Modules\Crm\Public\Fiches;
use App\Modules\Crm\Public\Funders;
use App\Modules\Crm\Public\Opportunities;
use App\Modules\Marches\Billing\BillingLocks;
use App\Modules\Marches\Money;
use App\Modules\Marches\Orders\CommitmentOrder;
use App\Modules\Marches\Tenders\Tender;
use App\Modules\Marches\Tenders\TenderLot;
use App\Modules\Sessions\Public\SessionLookup;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Writes public commitments and their lots (spec M1 § 4): the buyer is a
 * funder of the directory, a reference is unique per buyer, a commitment
 * always has a lot (« Lot unique » at creation). Its buyer does not change
 * while fundings are linked; a lot keeps the trainings of its linked
 * sessions and is not deleted while it has links.
 */
final class CommitmentWriter
{
    public const SESSION_PER_DOSSIER = 'Un lot au forfait par session ne se facture pas par dossier : choisissez un autre mode de facturation.';

    public const TENDER_TAKEN = 'Cet appel d\'offres a déjà son engagement.';

    /** The lot of a new commitment when the form names none. */
    public const FIRST_LOT = ['number' => '1', 'title' => 'Lot unique'];

    public const TENDER_NOT_WON = 'Cet appel d\'offres n\'est pas gagné.';

    /** @param array<string, mixed> $data */
    public function create(array $data, User $by): PublicCommitment
    {
        $tenderId = is_string($data['tender_id'] ?? null) && $data['tender_id'] !== '' ? $data['tender_id'] : null;
        // The appel d'offres first: its own refusal says more than a field of the copy.
        if ($tenderId !== null) {
            self::wonTender($tenderId, $by, lock: false);
        }
        $values = $this->validate($data, null);
        $members = $this->validateMembers($data, null) ?? [];
        // The first lot is named by the form (« 1 » / « Lot unique » when not sent); a won appel d'offres gives its won lots instead.
        $first = $tenderId === null ? self::validateFirstLot($data) : null;

        return DB::transaction(function () use ($values, $members, $tenderId, $first, $by): PublicCommitment {
            // One commitment per won appel d'offres, its won lots as lots (spec M3 § 3).
            $tender = $tenderId === null ? null : self::wonTender($tenderId, $by);
            $commitment = PublicCommitment::query()->create([...$values, 'created_by' => $by->getKey(), 'updated_by' => $by->getKey()]);
            $lots = $tender === null ? [] : self::wonLots($tender);
            foreach ($lots === [] ? [$first ?? self::FIRST_LOT] : $lots as $i => $lot) {
                $commitment->lots()->create([...$lot, 'position' => $i + 1]);
            }
            $this->syncMembers($commitment, $members);
            $tender?->forceFill(['commitment_id' => $commitment->id])->save();

            return $commitment;
        });
    }

    /** @param array<string, mixed> $data */
    public function update(PublicCommitment $commitment, array $data, User $by): PublicCommitment
    {
        $values = $this->validate($data, $commitment);
        $members = $this->validateMembers($data, $commitment);

        return DB::transaction(function () use ($commitment, $values, $members, $by): PublicCommitment {
            $commitment = PublicCommitment::query()->lockForUpdate()->findOrFail($commitment->id);
            if ($values['buyer_organisation_id'] !== $commitment->buyer_organisation_id && $this->hasFundingLinks($commitment)) {
                throw new UserFacingHttpException(422, 'Des financements de cet acheteur sont rattachés à cet engagement.');
            }
            if ($values['billing_mode_id'] !== $commitment->billing_mode_id && self::billingOf($values['billing_mode_id']) === 'dossier'
                && $commitment->lots()->get()->contains(fn (CommitmentLot $l) => $l->unit() === 'session')) {
                throw ValidationException::withMessages(['billing_mode_id' => self::SESSION_PER_DOSSIER]);
            }
            if ($values['billing_mode_id'] !== $commitment->billing_mode_id && BillingLocks::commitmentInvoiced($commitment->id)) {
                throw ValidationException::withMessages(['billing_mode_id' => BillingLocks::MODE_LOCKED]);
            }
            if (array_key_exists('company_id', $values) && $values['company_id'] !== $commitment->company_id && BillingLocks::commitmentInvoiced($commitment->id)) {
                throw ValidationException::withMessages(['company_id' => BillingLocks::COMPANY_LOCKED]);
            }
            $commitment->fill([...$values, 'updated_by' => $by->getKey()])->save();
            if ($members !== null) {
                $this->syncMembers($commitment, $members);
            }

            return $commitment;
        });
    }

    public function delete(PublicCommitment $commitment, User $by): void
    {
        DB::transaction(function () use ($commitment, $by): void {
            $commitment = PublicCommitment::query()->lockForUpdate()->findOrFail($commitment->id);
            $lots = $commitment->lots()->select('id');
            if (CommitmentSessionLink::query()->whereIn('lot_id', $lots)->exists() || CommitmentFundingLink::query()->whereIn('lot_id', $commitment->lots()->select('id'))->exists()
                || CommitmentOrder::query()->where('commitment_id', $commitment->id)->exists()) {
                throw new UserFacingHttpException(409, 'Cet engagement a des sessions, des financements ou des bons de commande rattachés : détachez-les d\'abord.');
            }
            $commitment->forceFill(['updated_by' => $by->getKey()])->save();
            $commitment->delete();
            // Soft delete: the foreign key never fires, so the appel d'offres is freed here for a new engagement.
            Tender::query()->where('commitment_id', $commitment->id)->update(['commitment_id' => null]);
        });
    }

    /**
     * Creates (no « id ») or updates a lot of $commitment.
     *
     * @param  array<string, mixed>  $lot
     */
    public function saveLot(PublicCommitment $commitment, array $lot, User $by): CommitmentLot
    {
        return DB::transaction(function () use ($commitment, $lot): CommitmentLot {
            $commitment = PublicCommitment::query()->lockForUpdate()->findOrFail($commitment->id);
            $existing = isset($lot['id']) ? $commitment->lots()->whereKey($lot['id'])->firstOrFail() : null;
            $values = $this->validateLot($lot, $commitment, $existing);
            if ($existing !== null && self::pricingChanged($existing, $values)
                && BillingLocks::lotPricingLocked($existing, $values['pricing_unit_id'] !== $existing->pricing_unit_id)) {
                throw ValidationException::withMessages(['unit_price' => BillingLocks::PRICING_LOCKED]);
            }
            $trainingIds = $values['training_ids'];
            unset($values['training_ids']);

            $existing ??= new CommitmentLot(['commitment_id' => $commitment->id, 'position' => (int) $commitment->lots()->max('position') + 1]);
            $this->keepLinkedTrainings($existing, $trainingIds);
            $existing->fill($values)->save();
            $this->syncTrainings($existing, $trainingIds);

            return $existing;
        });
    }

    /**
     * Whether the price, the pricing unit or the cancellation rate of $lot changes.
     *
     * @param  array<string, mixed>  $values
     */
    private static function pricingChanged(CommitmentLot $lot, array $values): bool
    {
        $differs = fn (mixed $a, mixed $b): bool => ($a === null) !== ($b === null)
            || ($a !== null && ! BigDecimal::of((string) $a)->isEqualTo(BigDecimal::of((string) $b)));

        return $values['pricing_unit_id'] !== $lot->pricing_unit_id
            || $differs($values['unit_price'], $lot->unit_price)
            || $differs($values['cancellation_rate'], $lot->cancellation_rate);
    }

    public function deleteLot(CommitmentLot $lot, User $by): void
    {
        DB::transaction(function () use ($lot): void {
            $lot = CommitmentLot::query()->lockForUpdate()->findOrFail($lot->id);
            if (CommitmentSessionLink::query()->where('lot_id', $lot->id)->exists() || CommitmentFundingLink::query()->where('lot_id', $lot->id)->exists()
                || CommitmentOrder::query()->where('lot_id', $lot->id)->exists()) {
                throw new UserFacingHttpException(409, 'Ce lot a des sessions, des financements ou des bons de commande rattachés.');
            }
            if (CommitmentLot::query()->where('commitment_id', $lot->commitment_id)->count() === 1) {
                throw new UserFacingHttpException(409, 'Un engagement garde au moins un lot.');
            }
            $lot->delete();
        });
    }

    /**
     * The first lot (first_lot_number, first_lot_title, and optional
     * first_lot_places, first_lot_unit_price, first_lot_hours,
     * first_lot_pricing_unit_id: the fields of the lot dialog).
     *
     * @param  array<string, mixed>  $data
     * @return array{number: string, title: string, places: ?int, unit_price: ?string, hours: ?string, pricing_unit_id: ?string}
     */
    private static function validateFirstLot(array $data): array
    {
        $optional = fn (string $key) => is_string($data[$key] ?? null) ? (trim($data[$key]) === '' ? null : trim($data[$key])) : ($data[$key] ?? null);
        $decimal = fn (string $key) => ($v = $optional($key)) === null ? null : (Money::normalise($v) ?? 'invalide');
        $lot = [
            'first_lot_number' => array_key_exists('first_lot_number', $data) ? trim((string) $data['first_lot_number']) : self::FIRST_LOT['number'],
            'first_lot_title' => array_key_exists('first_lot_title', $data) ? trim((string) $data['first_lot_title']) : self::FIRST_LOT['title'],
            'first_lot_places' => $optional('first_lot_places'),
            'first_lot_unit_price' => $decimal('first_lot_unit_price'),
            'first_lot_hours' => $decimal('first_lot_hours'),
            'first_lot_pricing_unit_id' => $optional('first_lot_pricing_unit_id'),
        ];
        Validator::make($lot, [
            'first_lot_number' => ['required', 'string', 'max:20'],
            'first_lot_title' => ['required', 'string', 'max:200'],
            'first_lot_places' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'first_lot_unit_price' => ['nullable', 'numeric', 'min:0'],
            'first_lot_hours' => ['nullable', 'numeric', 'min:0', 'max:999999'],
            'first_lot_pricing_unit_id' => ['nullable', ...self::item(ReferenceList::PricingUnit, null)],
        ], [
            'first_lot_number.required' => 'Indiquez le numéro du lot.',
            'first_lot_title.required' => 'Indiquez l\'intitulé du lot.',
            'first_lot_places.*' => 'Nombre de places invalide.',
            'first_lot_unit_price.*' => 'Prix invalide.',
            'first_lot_hours.*' => 'Nombre d\'heures invalide.',
            'first_lot_pricing_unit_id.*' => 'Valeur inconnue.',
            'max' => 'Valeur trop longue.',
        ])->validate();

        return [
            'number' => $lot['first_lot_number'],
            'title' => $lot['first_lot_title'],
            'places' => $lot['first_lot_places'] === null ? null : (int) $lot['first_lot_places'],
            'unit_price' => $lot['first_lot_unit_price'],
            'hours' => $lot['first_lot_hours'],
            'pricing_unit_id' => $lot['first_lot_pricing_unit_id'],
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function validate(array $data, ?PublicCommitment $commitment): array
    {
        $tenant = app(TenantContext::class)->id();
        $data['max_amount'] = ($data['max_amount'] ?? null) === null || $data['max_amount'] === '' ? null : (Money::normalise($data['max_amount']) ?? 'invalide');

        $validator = Validator::make($data, [
            'type_id' => ['required', ...self::item(ReferenceList::CommitmentType, $commitment?->type_id)],
            'buyer_organisation_id' => ['required', 'uuid'],
            'reference' => ['nullable', 'string', 'max:100'],
            'title' => ['required', 'string', 'max:200'],
            'das_id' => ['nullable', ...self::item(ReferenceList::Das, $commitment?->das_id)],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'max_amount' => ['nullable', 'numeric', 'min:0'],
            'billing_mode_id' => ['nullable', ...self::item(ReferenceList::CommitmentBillingMode, $commitment?->billing_mode_id)],
            'own_role_id' => ['nullable', ...self::item(ReferenceList::TenderRole, $commitment?->own_role_id)],
            'responsible_user_id' => ['nullable', 'uuid', Rule::exists('users', 'id')->where('tenant_id', $tenant)],
            'company_id' => ['nullable', 'uuid', Rule::exists('companies', 'id')->where('tenant_id', $tenant)->whereNull('deleted_at')],
            'notes' => ['nullable', 'string', 'max:5000'],
            // Absent: unchanged (a new commitment: not exported).
            'region_export' => ['sometimes', 'boolean'],
        ], [
            'type_id.required' => 'Choisissez le type d\'engagement.',
            'buyer_organisation_id.required' => 'Choisissez un financeur de l\'annuaire.',
            'buyer_organisation_id.uuid' => 'Choisissez un financeur de l\'annuaire.',
            'title.required' => 'Indiquez l\'intitulé.',
            'starts_on.required' => 'Indiquez la date de début.',
            'ends_on.required' => 'Indiquez la date de fin.',
            'ends_on.after_or_equal' => 'La fin ne peut pas précéder le début.',
            'max_amount.numeric' => 'Montant invalide.',
            'date_format' => 'Date invalide.',
            'max' => 'Texte trop long.',
            'uuid' => 'Valeur inconnue.',
            'exists' => 'Valeur inconnue.',
        ]);
        $validator->after(function ($v) use ($data, $commitment): void {
            $buyer = (string) ($data['buyer_organisation_id'] ?? '');
            if ($buyer !== '' && ! $v->errors()->has('buyer_organisation_id') && app(Funders::class)->find($buyer) === null) {
                $v->errors()->add('buyer_organisation_id', 'Choisissez un financeur de l\'annuaire.');
            }
            $reference = trim((string) ($data['reference'] ?? ''));
            if ($reference !== '' && PublicCommitment::query()->where('buyer_organisation_id', $buyer)->where('reference', $reference)
                ->when($commitment, fn ($q) => $q->whereKeyNot($commitment->id))->exists()) {
                $v->errors()->add('reference', 'Ce numéro existe déjà pour cet acheteur.');
            }
        });
        $values = $validator->validate();
        $values['reference'] = trim((string) ($values['reference'] ?? '')) ?: null;

        // The billing company (M4) is chosen at the first invoice: a form that does not send it keeps it.
        return [...array_fill_keys(['das_id', 'max_amount', 'billing_mode_id', 'own_role_id', 'responsible_user_id', 'notes'], null), ...$values];
    }

    /**
     * @param  array<string, mixed>  $lot
     * @return array<string, mixed>
     */
    private function validateLot(array $lot, PublicCommitment $commitment, ?CommitmentLot $existing): array
    {
        $lot['unit_price'] = ($lot['unit_price'] ?? null) === null || $lot['unit_price'] === '' ? null : (Money::normalise($lot['unit_price']) ?? 'invalide');
        $lot['hours'] = ($lot['hours'] ?? null) === null || $lot['hours'] === '' ? null : (Money::normalise($lot['hours']) ?? 'invalide');
        $lot['cancellation_rate'] = ($lot['cancellation_rate'] ?? null) === null || $lot['cancellation_rate'] === '' ? null : (Money::normalise((string) $lot['cancellation_rate']) ?? 'invalide');
        $lot['training_ids'] = array_values(array_unique(array_map('strval', (array) ($lot['training_ids'] ?? []))));

        $validator = Validator::make($lot, [
            'number' => ['required', 'string', 'max:20'],
            'title' => ['required', 'string', 'max:200'],
            'places' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'unit_price' => ['nullable', 'numeric', 'min:0'],
            'pricing_unit_id' => ['nullable', ...self::item(ReferenceList::PricingUnit, $existing?->pricing_unit_id)],
            'hours' => ['nullable', 'numeric', 'min:0', 'max:999999'],
            'sessions' => ['nullable', 'integer', 'min:0', 'max:10000'],
            'cancellation_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'training_ids' => ['array'],
            'training_ids.*' => ['uuid'],
            // Région export (M6b): absent keys keep the lot's values (a new lot: the defaults of the table).
            'region_agora' => ['sometimes', 'boolean'],
            'region_contract_number' => ['sometimes', 'nullable', 'string', 'max:50'],
            'region_general_objective_id' => ['sometimes', 'nullable', ...self::item(ReferenceList::RegionGeneralObjective, $existing?->region_general_objective_id)],
            'region_remuneration_open' => ['sometimes', 'boolean'],
        ], [
            'number.required' => 'Indiquez le numéro du lot.',
            'title.required' => 'Indiquez l\'intitulé du lot.',
            'places.integer' => 'Nombre de places invalide.',
            'places.min' => 'Nombre de places invalide.',
            'unit_price.numeric' => 'Prix invalide.',
            'hours.numeric' => 'Nombre d\'heures invalide.',
            'sessions.*' => 'Nombre de sessions invalide.',
            'cancellation_rate.*' => 'Taux invalide (0 à 100).',
            'training_ids.*.uuid' => 'Formation inconnue.',
            'boolean' => 'Valeur invalide.',
            'max' => 'Valeur trop longue.',
            'uuid' => 'Valeur inconnue.',
            'exists' => 'Valeur inconnue.',
        ]);
        $validator->after(function ($v) use ($lot, $commitment, $existing): void {
            $unitId = ($lot['pricing_unit_id'] ?? null) === null ? null : (string) $lot['pricing_unit_id'];
            if (! $v->errors()->has('pricing_unit_id') && CommitmentLot::unitOf($unitId) === 'session' && self::billingOf($commitment->billing_mode_id) === 'dossier') {
                $v->errors()->add('pricing_unit_id', self::SESSION_PER_DOSSIER);
            }
            $ids = array_filter($lot['training_ids'], fn (string $id) => Str::isUuid($id));
            if (count(app(Trainings::class)->findMany(array_values($ids))) !== count($lot['training_ids'])) {
                $v->errors()->add('training_ids', 'Formation inconnue.');
            }
            if (CommitmentLot::query()->where('commitment_id', $commitment->id)->where('number', trim((string) ($lot['number'] ?? '')))
                ->when($existing?->exists, fn ($q) => $q->whereKeyNot($existing?->id))->exists()) {
                $v->errors()->add('number', 'Ce numéro de lot existe déjà.');
            }
        });
        $values = $validator->validate();
        if (array_key_exists('region_contract_number', $values)) {
            $values['region_contract_number'] = trim((string) $values['region_contract_number']) ?: null;
        }

        $values = [...array_fill_keys(['places', 'unit_price', 'pricing_unit_id', 'hours', 'sessions', 'cancellation_rate'], null), ...$values, 'number' => trim((string) $values['number'])];
        // The cancellation fee belongs to « session » lots only.
        if (CommitmentLot::unitOf($values['pricing_unit_id']) !== 'session') {
            $values['cancellation_rate'] = null;
        }

        return $values;
    }

    /**
     * A lot that covers given trainings keeps the training of each session
     * linked to it.
     *
     * @param  list<string>  $trainingIds
     */
    private function keepLinkedTrainings(CommitmentLot $lot, array $trainingIds): void
    {
        if (! $lot->exists || $trainingIds === []) {
            return;
        }
        $sessionIds = CommitmentSessionLink::query()->where('lot_id', $lot->id)->pluck('training_session_id')->all();
        $linked = array_unique(array_column(SessionLookup::many($sessionIds), 'training_id'));
        if (array_diff($linked, $trainingIds) !== []) {
            throw ValidationException::withMessages(['training_ids' => 'Une session de cette formation est rattachée au lot.']);
        }
    }

    /** @param list<string> $trainingIds */
    private function syncTrainings(CommitmentLot $lot, array $trainingIds): void
    {
        $current = $lot->trainingIds();
        CommitmentLotTraining::query()->where('lot_id', $lot->id)->whereIn('training_id', array_diff($current, $trainingIds))->get()->each->delete();
        foreach (array_diff($trainingIds, $current) as $trainingId) {
            CommitmentLotTraining::query()->create(['lot_id' => $lot->id, 'training_id' => $trainingId]);
        }
    }

    private function hasFundingLinks(PublicCommitment $commitment): bool
    {
        return CommitmentFundingLink::query()->whereIn('lot_id', $commitment->lots()->withTrashed()->select('id'))->exists();
    }

    /**
     * The groupement typed on the form (null when the form does not send it):
     * other members once each, a share between 0 and 100 %.
     *
     * @param  array<string, mixed>  $data
     * @return list<array{organisation_id: string, role_id: string, share: ?string}>|null
     */
    private function validateMembers(array $data, ?PublicCommitment $commitment): ?array
    {
        if (! array_key_exists('members', $data)) {
            return null;
        }
        $rows = array_values(array_filter(is_array($data['members']) ? $data['members'] : [], 'is_array'));
        foreach ($rows as $i => $row) {
            $share = $row['share'] ?? null;
            $rows[$i]['share'] = $share === null || $share === '' ? null : str_replace(',', '.', trim((string) $share));
        }
        $keep = $commitment === null ? [] : CommitmentMember::query()->where('commitment_id', $commitment->id)->pluck('role_id')->all();
        $share = 'La part est comprise entre 0 et 100 %.';

        $validator = Validator::make(['members' => $rows], [
            'members' => ['array', 'max:20'],
            'members.*.organisation_id' => ['required', 'uuid'],
            'members.*.role_id' => ['required', 'bail', 'uuid', Rule::exists('reference_items', 'id')
                ->where('tenant_id', app(TenantContext::class)->id())->where('list', ReferenceList::TenderRole->value)->whereNull('deleted_at')
                ->where(fn ($q) => $q->where('is_active', true)->orWhereIn('id', $keep))],
            'members.*.share' => ['nullable', 'numeric', 'min:0', 'max:100', 'decimal:0,2'],
        ], [
            'members.*.organisation_id.required' => 'Choisissez un membre.',
            'members.*.organisation_id.uuid' => 'Choisissez une entreprise de l\'annuaire.',
            'members.*.role_id.required' => 'Choisissez son rôle.',
            'members.*.share.numeric' => $share,
            'members.*.share.min' => $share,
            'members.*.share.max' => $share,
            'members.*.share.decimal' => 'La part a deux décimales au plus.',
            'members.max' => 'Vingt membres au plus.',
            'uuid' => 'Valeur inconnue.',
            'exists' => 'Valeur inconnue.',
        ]);
        $validator->after(function ($v) use ($rows): void {
            $ids = array_map(fn (array $r) => (string) ($r['organisation_id'] ?? ''), $rows);
            if (count($ids) !== count(array_unique($ids))) {
                $v->errors()->add('members', 'Un membre figure deux fois dans le groupement.');
            }
            foreach ($ids as $i => $id) {
                if (Str::isUuid($id) && app(Fiches::class)->organisation($id) === null) {
                    $v->errors()->add("members.{$i}.organisation_id", 'Choisissez une entreprise de l\'annuaire.');
                }
            }
        });

        return array_map(fn (array $r) => ['organisation_id' => (string) $r['organisation_id'], 'role_id' => (string) $r['role_id'], 'share' => $r['share']],
            $validator->validate()['members'] ?? []);
    }

    /** @param list<array{organisation_id: string, role_id: string, share: ?string}> $members */
    private function syncMembers(PublicCommitment $commitment, array $members): void
    {
        CommitmentMember::query()->where('commitment_id', $commitment->id)->delete();
        foreach ($members as $member) {
            CommitmentMember::query()->create([...$member, 'commitment_id' => $commitment->id]);
        }
    }

    /** The appel d'offres $by may see, won and still without commitment (locked); refused in French otherwise. */
    private static function wonTender(string $id, User $by, bool $lock = true): Tender
    {
        $tender = Str::isUuid($id) ? Tender::query()->when($lock, fn ($q) => $q->lockForUpdate())->find($id) : null;
        $opportunity = $tender === null ? null : app(Opportunities::class)->find($tender->opportunity_id, $by);
        if ($tender === null || $opportunity === null) {
            throw ValidationException::withMessages(['tender_id' => 'Cet appel d\'offres n\'existe pas.']);
        }
        if ($tender->commitment_id !== null) {
            throw ValidationException::withMessages(['tender_id' => self::TENDER_TAKEN]);
        }
        if ($opportunity['outcome'] !== 'won') {
            throw ValidationException::withMessages(['tender_id' => self::TENDER_NOT_WON]);
        }

        return $tender;
    }

    /**
     * The won lots of $tender: number and title, in number order.
     *
     * @return list<array{number: string, title: string}>
     */
    public static function wonLots(Tender $tender): array
    {
        $won = ReferenceItem::withTrashed()->where('list', ReferenceList::TenderLotResult)->get(['id', 'meta'])
            ->filter(fn (ReferenceItem $i) => ($i->meta['outcome'] ?? null) === 'won')->pluck('id')->all();

        return TenderLot::query()->where('tender_id', $tender->id)->whereIn('result_id', $won)->orderBy('number')->orderBy('id')->get(['number', 'title'])
            ->map(fn (TenderLot $l) => ['number' => $l->number, 'title' => $l->title])->values()->all();
    }

    /** meta.billing of a billing mode item, null when none. */
    private static function billingOf(?string $billingModeId): ?string
    {
        $meta = $billingModeId === null ? null : ReferenceItem::withTrashed()->whereKey($billingModeId)->value('meta');

        return is_array($meta) && is_string($meta['billing'] ?? null) ? $meta['billing'] : null;
    }

    /**
     * An active item of $list of the organisme, or the one already stored.
     *
     * @return list<mixed>
     */
    private static function item(ReferenceList $list, ?string $keep): array
    {
        return ['bail', 'uuid', Rule::exists('reference_items', 'id')
            ->where('tenant_id', app(TenantContext::class)->id())
            ->where('list', $list->value)
            ->whereNull('deleted_at')
            ->where(fn ($q) => $q->where('is_active', true)->when($keep !== null, fn ($q2) => $q2->orWhere('id', $keep)))];
    }
}
