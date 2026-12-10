<?php

namespace App\Modules\Marches\Orders;

use App\Modules\Core\Users\User;
use App\Modules\Marches\Commitments\CommitmentLot;
use App\Modules\Marches\Commitments\CommitmentSessionLink;
use App\Modules\Marches\Commitments\PublicCommitment;
use App\Modules\Marches\Links\SessionLinks;
use App\Modules\Marches\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Writes the purchase orders of a commitment (spec M2 § 4.2): a number
 * unique in the commitment, one order per session; the session targeted is
 * filed under the order's lot (SessionLinks) in the same transaction, never
 * moved from another lot.
 */
final class OrderWriter
{
    public function __construct(private readonly SessionLinks $sessionLinks) {}

    /**
     * Creates (no « id ») or updates an order of $commitment.
     *
     * @param  array<string, mixed>  $data
     */
    public function save(PublicCommitment $commitment, array $data, User $by): CommitmentOrder
    {
        return DB::transaction(function () use ($commitment, $data, $by): CommitmentOrder {
            $commitment = PublicCommitment::query()->lockForUpdate()->findOrFail($commitment->id);
            $existing = isset($data['id']) && $data['id'] !== null
                ? CommitmentOrder::query()->where('commitment_id', $commitment->id)->whereKey($data['id'])->firstOrFail()
                : null;
            $lot = CommitmentLot::query()->where('commitment_id', $commitment->id)->whereKey((string) ($data['lot_id'] ?? ''))->first()
                ?? throw new NotFoundHttpException;
            $values = $this->validate($data, $commitment, $existing);

            $sessionId = $values['training_session_id'];
            if ($sessionId !== null) {
                $this->fileSession($lot, $sessionId, $by);
            }

            $order = $existing ?? new CommitmentOrder(['commitment_id' => $commitment->id, 'created_by' => $by->getKey()]);
            $order->fill([...$values, 'lot_id' => $lot->id, 'updated_by' => $by->getKey()])->save();

            return $order;
        });
    }

    public function delete(CommitmentOrder $order, User $by): void
    {
        $order->forceFill(['updated_by' => $by->getKey()])->save();
        $order->delete();
    }

    /** The warning shown when the order's period goes beyond the commitment's (accepted). */
    public static function periodWarning(CommitmentOrder $order, PublicCommitment $commitment): ?string
    {
        $before = $order->starts_on !== null && $order->starts_on->lt($commitment->starts_on);
        $after = $order->ends_on !== null && $order->ends_on->gt($commitment->ends_on);

        return $before || $after ? 'La période du bon de commande dépasse celle du marché.' : null;
    }

    private function fileSession(CommitmentLot $lot, string $sessionId, User $by): void
    {
        $current = CommitmentSessionLink::query()->where('training_session_id', $sessionId)->value('lot_id');
        if ($current === null) {
            try {
                $this->sessionLinks->attach($lot, $sessionId, $by);
            } catch (ValidationException $e) {
                throw ValidationException::withMessages(['session_id' => $e->errors()['session_id'] ?? array_merge(...array_values($e->errors()))]);
            }

            return;
        }
        if ($current !== $lot->id) {
            throw ValidationException::withMessages(['session_id' => 'Cette session est rattachée à un autre lot.']);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function validate(array $data, PublicCommitment $commitment, ?CommitmentOrder $existing): array
    {
        foreach (['hours', 'amount'] as $key) {
            $data[$key] = ($data[$key] ?? null) === null || $data[$key] === '' ? null : (Money::normalise($data[$key]) ?? 'invalide');
        }
        $data['session_id'] = ($data['session_id'] ?? null) === '' ? null : ($data['session_id'] ?? null);
        foreach (['starts_on', 'ends_on'] as $key) {
            $data[$key] = ($data[$key] ?? null) === '' ? null : ($data[$key] ?? null);
        }

        $validator = Validator::make($data, [
            'number' => ['required', 'string', 'max:50'],
            'ordered_on' => ['required', 'date_format:Y-m-d'],
            'session_id' => ['nullable', 'uuid'],
            'places' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'hours' => ['nullable', 'numeric', 'min:0', 'max:999999'],
            'amount' => ['nullable', 'numeric', 'min:0'],
            'starts_on' => ['nullable', 'date_format:Y-m-d'],
            'ends_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ], [
            'number.required' => 'Indiquez le numéro du bon de commande.',
            'ordered_on.required' => 'Indiquez la date du bon de commande.',
            'places.integer' => 'Nombre de places invalide.',
            'places.min' => 'Nombre de places invalide.',
            'places.max' => 'Nombre de places invalide.',
            'hours.numeric' => 'Nombre d\'heures invalide.',
            'hours.max' => 'Nombre d\'heures invalide.',
            'amount.numeric' => 'Montant invalide.',
            'ends_on.after_or_equal' => 'La fin ne peut pas précéder le début.',
            'date_format' => 'Date invalide.',
            'max' => 'Texte trop long.',
            'uuid' => 'Session inconnue.',
        ]);
        $validator->after(function ($v) use ($data, $commitment, $existing): void {
            $number = trim((string) ($data['number'] ?? ''));
            if ($number !== '' && CommitmentOrder::query()->where('commitment_id', $commitment->id)->where('number', $number)
                ->when($existing, fn ($q) => $q->whereKeyNot($existing->id))->exists()) {
                $v->errors()->add('number', 'Ce numéro de bon de commande existe déjà pour ce marché.');
            }
            $session = $data['session_id'];
            if (is_string($session) && ! $v->errors()->has('session_id') && CommitmentOrder::query()->where('training_session_id', $session)
                ->when($existing, fn ($q) => $q->whereKeyNot($existing->id))->exists()) {
                $v->errors()->add('session_id', 'Cette session a déjà un bon de commande.');
            }
        });
        $values = $validator->validate();

        return [
            'number' => trim((string) $values['number']),
            'ordered_on' => $values['ordered_on'],
            'training_session_id' => $values['session_id'] ?? null,
            'places' => $values['places'] ?? null,
            'hours' => $values['hours'] ?? null,
            'amount' => $values['amount'] ?? null,
            'starts_on' => $values['starts_on'] ?? null,
            'ends_on' => $values['ends_on'] ?? null,
            'notes' => $values['notes'] ?? null,
        ];
    }
}
