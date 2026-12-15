<?php

namespace App\Modules\Marches\Orders;

use App\Modules\Core\Users\User;
use App\Modules\Crm\Public\Funders;
use App\Modules\Marches\Billing\BillingLocks;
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
 * moved from another lot. An order of a « session » lot covers several
 * sessions (spec 2026-12-15 § 4.2), none invoiced may leave it; any order
 * may name the funder invoiced instead of the buyer (§ 4.3), frozen once
 * one of its sessions is invoiced.
 */
final class OrderWriter
{
    public const SESSION_TAKEN = 'Cette session a déjà un bon de commande.';

    public const SESSION_INVOICED = 'Cette session est déjà facturée : faites d\'abord un avoir.';

    public const BILL_TO_LOCKED = 'Une session de ce bon est facturée : son destinataire ne change plus (faites d\'abord un avoir).';

    public const BILL_TO_UNKNOWN = 'Choisissez un financeur de l\'annuaire.';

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
            $existing = isset($data['id'])
                ? CommitmentOrder::query()->where('commitment_id', $commitment->id)->whereKey($data['id'])->firstOrFail()
                : null;
            $lot = CommitmentLot::query()->where('commitment_id', $commitment->id)->whereKey((string) ($data['lot_id'] ?? ''))->first()
                ?? throw new NotFoundHttpException;
            $multi = $lot->unit() === 'session';
            $values = $this->validate($data, $commitment, $existing, $multi);
            $sessionIds = $values['session_ids'];
            unset($values['session_ids']);
            // The buyer itself is no other recipient.
            if ($values['bill_to_organisation_id'] === $commitment->buyer_organisation_id) {
                $values['bill_to_organisation_id'] = null;
            }

            $before = $existing === null ? [] : OrderSessions::forOrders(collect([$existing]))[$existing->id];
            if ($existing !== null && $existing->lot_id === $lot->id
                && $values['bill_to_organisation_id'] !== $existing->bill_to_organisation_id
                && BillingLocks::sessionsInvoiced($commitment->id, $lot->id, $before)) {
                throw ValidationException::withMessages(['bill_to_organisation_id' => self::BILL_TO_LOCKED]);
            }
            $removed = $existing === null ? [] : array_values(array_diff($before, $multi ? $sessionIds : array_filter([$values['training_session_id']])));
            if ($existing !== null && BillingLocks::sessionsInvoiced($commitment->id, $existing->lot_id, $removed)) {
                throw ValidationException::withMessages([$multi ? 'session_ids' : 'session_id' => self::SESSION_INVOICED]);
            }

            foreach ($multi ? $sessionIds : array_filter([$values['training_session_id']]) as $sessionId) {
                $this->fileSession($lot, $sessionId, $by, $multi ? 'session_ids' : 'session_id');
            }

            $order = $existing ?? new CommitmentOrder(['commitment_id' => $commitment->id, 'created_by' => $by->getKey()]);
            $order->fill([...$values, 'lot_id' => $lot->id, 'updated_by' => $by->getKey()])->save();

            CommitmentOrderSession::query()->where('order_id', $order->id)->whereNotIn('training_session_id', $multi ? $sessionIds : [])->get()->each->delete();
            if ($multi) {
                $kept = CommitmentOrderSession::query()->where('order_id', $order->id)->pluck('training_session_id')->map(fn ($id) => (string) $id)->all();
                foreach (array_diff($sessionIds, $kept) as $sessionId) {
                    CommitmentOrderSession::query()->create(['order_id' => $order->id, 'training_session_id' => $sessionId, 'created_by' => $by->getKey()]);
                }
            }

            return $order;
        });
    }

    public function delete(CommitmentOrder $order, User $by): void
    {
        DB::transaction(function () use ($order, $by): void {
            PublicCommitment::query()->lockForUpdate()->findOrFail($order->commitment_id);
            $sessions = OrderSessions::forOrders(collect([$order]))[$order->id];
            if (BillingLocks::sessionsInvoiced($order->commitment_id, $order->lot_id, $sessions)) {
                throw ValidationException::withMessages(['session_ids' => self::SESSION_INVOICED]);
            }
            CommitmentOrderSession::query()->where('order_id', $order->id)->get()->each->delete();
            $order->forceFill(['updated_by' => $by->getKey()])->save();
            $order->delete();
        });
    }

    /** The warning shown when the order's period goes beyond the commitment's (accepted). */
    public static function periodWarning(CommitmentOrder $order, PublicCommitment $commitment): ?string
    {
        $before = $order->starts_on !== null && $order->starts_on->lt($commitment->starts_on);
        $after = $order->ends_on !== null && $order->ends_on->gt($commitment->ends_on);

        return $before || $after ? 'La période du bon de commande dépasse celle du marché.' : null;
    }

    private function fileSession(CommitmentLot $lot, string $sessionId, User $by, string $field = 'session_id'): void
    {
        $current = CommitmentSessionLink::query()->where('training_session_id', $sessionId)->value('lot_id');
        if ($current === null) {
            try {
                $this->sessionLinks->attach($lot, $sessionId, $by);
            } catch (ValidationException $e) {
                throw ValidationException::withMessages([$field => $e->errors()['session_id'] ?? array_merge(...array_values($e->errors()))]);
            }

            return;
        }
        if ($current !== $lot->id) {
            throw ValidationException::withMessages([$field => 'Cette session est rattachée à un autre lot.']);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function validate(array $data, PublicCommitment $commitment, ?CommitmentOrder $existing, bool $multi): array
    {
        // A « session » lot orders several sessions (session_ids, sessions); any other lot one session (session_id).
        if ($multi) {
            $data['session_id'] = null;
            $data['session_ids'] = array_values(array_unique(array_filter((array) ($data['session_ids'] ?? []), fn ($id) => $id !== null && $id !== '')));
            $data['sessions'] = ($data['sessions'] ?? null) === '' ? null : ($data['sessions'] ?? null);
        } else {
            $data['session_ids'] = [];
            $data['sessions'] = null;
        }
        $data['bill_to_organisation_id'] = ($data['bill_to_organisation_id'] ?? null) === '' ? null : ($data['bill_to_organisation_id'] ?? null);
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
            'session_ids' => ['array', 'max:500'],
            'session_ids.*' => ['uuid'],
            'sessions' => ['nullable', 'integer', 'min:0', 'max:10000'],
            'bill_to_organisation_id' => ['nullable', 'uuid'],
            'places' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'hours' => ['nullable', 'numeric', 'min:0', 'max:999999'],
            'amount' => ['nullable', 'numeric', 'min:0'],
            'starts_on' => ['nullable', 'date_format:Y-m-d'],
            'ends_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ], [
            'number.required' => 'Indiquez le numéro du bon de commande.',
            'ordered_on.required' => 'Indiquez la date du bon de commande.',
            'sessions.integer' => 'Nombre de sessions invalide.',
            'sessions.min' => 'Nombre de sessions invalide.',
            'sessions.max' => 'Nombre de sessions invalide.',
            'session_ids.*.uuid' => 'Session inconnue.',
            'bill_to_organisation_id.uuid' => self::BILL_TO_UNKNOWN,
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
            if (is_string($session) && ! $v->errors()->has('session_id') && OrderSessions::targeted($session, $existing?->id)) {
                $v->errors()->add('session_id', self::SESSION_TAKEN);
            }
            foreach ($data['session_ids'] as $i => $id) {
                if (is_string($id) && ! $v->errors()->has("session_ids.{$i}") && OrderSessions::targeted($id, $existing?->id)) {
                    $v->errors()->add('session_ids', self::SESSION_TAKEN);
                    break;
                }
            }
            $billTo = $data['bill_to_organisation_id'];
            if (is_string($billTo) && ! $v->errors()->has('bill_to_organisation_id') && $billTo !== $commitment->buyer_organisation_id
                && app(Funders::class)->find($billTo) === null) {
                $v->errors()->add('bill_to_organisation_id', self::BILL_TO_UNKNOWN);
            }
        });
        $values = $validator->validate();

        return [
            'number' => trim((string) $values['number']),
            'ordered_on' => $values['ordered_on'],
            'training_session_id' => $values['session_id'] ?? null,
            'session_ids' => $data['session_ids'],
            'sessions' => isset($values['sessions']) ? (int) $values['sessions'] : null,
            'bill_to_organisation_id' => $values['bill_to_organisation_id'] ?? null,
            'places' => $values['places'] ?? null,
            'hours' => $values['hours'] ?? null,
            'amount' => $values['amount'] ?? null,
            'starts_on' => $values['starts_on'] ?? null,
            'ends_on' => $values['ends_on'] ?? null,
            'notes' => $values['notes'] ?? null,
        ];
    }
}
