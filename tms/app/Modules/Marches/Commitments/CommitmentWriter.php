<?php

namespace App\Modules\Marches\Commitments;

use App\Exceptions\UserFacingHttpException;
use App\Modules\Catalogue\Trainings;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Core\Tenancy\TenantContext;
use App\Modules\Core\Users\User;
use App\Modules\Crm\Public\Funders;
use App\Modules\Marches\Money;
use App\Modules\Marches\Orders\CommitmentOrder;
use App\Modules\Sessions\Public\SessionLookup;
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
    /** @param array<string, mixed> $data */
    public function create(array $data, User $by): PublicCommitment
    {
        $values = $this->validate($data, null);

        return DB::transaction(function () use ($values, $by): PublicCommitment {
            $commitment = PublicCommitment::query()->create([...$values, 'created_by' => $by->getKey(), 'updated_by' => $by->getKey()]);
            $commitment->lots()->create(['number' => '1', 'title' => 'Lot unique', 'position' => 1]);

            return $commitment;
        });
    }

    /** @param array<string, mixed> $data */
    public function update(PublicCommitment $commitment, array $data, User $by): PublicCommitment
    {
        $values = $this->validate($data, $commitment);

        return DB::transaction(function () use ($commitment, $values, $by): PublicCommitment {
            $commitment = PublicCommitment::query()->lockForUpdate()->findOrFail($commitment->id);
            if ($values['buyer_organisation_id'] !== $commitment->buyer_organisation_id && $this->hasFundingLinks($commitment)) {
                throw new UserFacingHttpException(422, 'Des financements de cet acheteur sont rattachés à cet engagement.');
            }
            $commitment->fill([...$values, 'updated_by' => $by->getKey()])->save();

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
            $trainingIds = $values['training_ids'];
            unset($values['training_ids']);

            $existing ??= new CommitmentLot(['commitment_id' => $commitment->id, 'position' => (int) $commitment->lots()->max('position') + 1]);
            $this->keepLinkedTrainings($existing, $trainingIds);
            $existing->fill($values)->save();
            $this->syncTrainings($existing, $trainingIds);

            return $existing;
        });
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
            'responsible_user_id' => ['nullable', 'uuid', Rule::exists('users', 'id')->where('tenant_id', $tenant)],
            'notes' => ['nullable', 'string', 'max:5000'],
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

        return [...array_fill_keys(['das_id', 'max_amount', 'billing_mode_id', 'responsible_user_id', 'notes'], null), ...$values];
    }

    /**
     * @param  array<string, mixed>  $lot
     * @return array<string, mixed>
     */
    private function validateLot(array $lot, PublicCommitment $commitment, ?CommitmentLot $existing): array
    {
        $lot['unit_price'] = ($lot['unit_price'] ?? null) === null || $lot['unit_price'] === '' ? null : (Money::normalise($lot['unit_price']) ?? 'invalide');
        $lot['hours'] = ($lot['hours'] ?? null) === null || $lot['hours'] === '' ? null : (Money::normalise($lot['hours']) ?? 'invalide');
        $lot['training_ids'] = array_values(array_unique(array_map('strval', (array) ($lot['training_ids'] ?? []))));

        $validator = Validator::make($lot, [
            'number' => ['required', 'string', 'max:20'],
            'title' => ['required', 'string', 'max:200'],
            'places' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'unit_price' => ['nullable', 'numeric', 'min:0'],
            'pricing_unit_id' => ['nullable', ...self::item(ReferenceList::PricingUnit, $existing?->pricing_unit_id)],
            'hours' => ['nullable', 'numeric', 'min:0', 'max:999999'],
            'training_ids' => ['array'],
            'training_ids.*' => ['uuid'],
        ], [
            'number.required' => 'Indiquez le numéro du lot.',
            'title.required' => 'Indiquez l\'intitulé du lot.',
            'places.integer' => 'Nombre de places invalide.',
            'places.min' => 'Nombre de places invalide.',
            'unit_price.numeric' => 'Prix invalide.',
            'hours.numeric' => 'Nombre d\'heures invalide.',
            'training_ids.*.uuid' => 'Formation inconnue.',
            'max' => 'Valeur trop longue.',
            'uuid' => 'Valeur inconnue.',
            'exists' => 'Valeur inconnue.',
        ]);
        $validator->after(function ($v) use ($lot, $commitment, $existing): void {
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

        return [...array_fill_keys(['places', 'unit_price', 'pricing_unit_id', 'hours'], null), ...$values, 'number' => trim((string) $values['number'])];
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
