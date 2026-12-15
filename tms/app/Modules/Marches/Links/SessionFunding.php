<?php

namespace App\Modules\Marches\Links;

use App\Modules\Core\References\ReferenceItem;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Core\Users\User;
use App\Modules\Marches\Commitments\CommitmentFundingLink;
use App\Modules\Marches\Commitments\CommitmentLot;
use App\Modules\Marches\Commitments\CommitmentSessionLink;
use App\Modules\Marches\Money;
use App\Modules\Sessions\Public\SessionFundings;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * « Financer les stagiaires par ce marché » (spec 2026-12-13): every
 * trainee of a session filed under the lot that no funding of the buyer
 * covers yet gets an agreed funding of the buyer (Sessions\Public\
 * SessionFundings), linked to the lot, in one transaction. The amount
 * comes from the lot (meta.unit of its pricing unit): hour → planned
 * minutes × price / 60, place → price per trainee; otherwise (flat, no
 * price) the amount typed, for each funding. Integer cents.
 *
 * @phpstan-type Plan array{targets: list<array{dossier_id: string, dossier_line_id: ?string, enrolment_id: ?string, trainees: int, amount_cents: ?int}>, trainees: int, amount_cents: ?int, needs_amount: bool, out_of_reach: int}
 */
final class SessionFunding
{
    public const NOTHING = 'Tous les stagiaires de cette session ont déjà un financement de l\'acheteur.';

    /** @return Plan */
    public static function plan(CommitmentLot $lot, string $sessionId, User $by): array
    {
        // A « session » lot is billed per session: its trainees take no funding.
        if ($lot->unit() === 'session') {
            return ['targets' => [], 'trainees' => 0, 'amount_cents' => 0, 'needs_amount' => false, 'out_of_reach' => 0];
        }
        $buyer = (string) $lot->commitment()->value('buyer_organisation_id');
        $unfunded = SessionFundings::unfunded($sessionId, $buyer, $by);
        $unit = self::unit($lot);

        $targets = array_map(fn (array $t) => [
            'dossier_id' => $t['dossier_id'],
            'dossier_line_id' => $t['dossier_line_id'],
            'enrolment_id' => $t['enrolment_id'],
            'trainees' => count($t['enrolment_ids']),
            'amount_cents' => self::amountCents($lot, $unit, $t['planned_minutes'], count($t['enrolment_ids'])),
        ], $unfunded['targets']);
        $needsAmount = $targets !== [] && in_array(null, array_column($targets, 'amount_cents'), true);

        return [
            'targets' => $targets,
            'trainees' => array_sum(array_column($targets, 'trainees')),
            'amount_cents' => $needsAmount ? null : array_sum(array_column($targets, 'amount_cents')),
            'needs_amount' => $needsAmount,
            'out_of_reach' => $unfunded['out_of_reach'],
        ];
    }

    /**
     * The funding type a new funding of the buyer takes by default: that of
     * its latest funding, else the active type whose label its name holds
     * (« Région Grand Est » → « Région », « France Travail Hauts-de-France »
     * → « France Travail », the longest label first); null otherwise
     * (chosen in the dialog). A prefill only: the user may change it.
     */
    public static function fundingTypeOf(string $buyer, string $buyerName): ?string
    {
        $last = SessionFundings::lastFundingType($buyer);
        if ($last !== null && ReferenceItem::query()->where('list', ReferenceList::FundingType->value)->where('is_active', true)->whereKey($last)->exists()) {
            return $last;
        }
        $name = mb_strtolower($buyerName);
        $types = ReferenceItem::query()->where('list', ReferenceList::FundingType->value)->where('is_active', true)->get(['id', 'label'])
            ->sortByDesc(fn (ReferenceItem $t) => mb_strlen((string) $t->label));
        foreach ($types as $type) {
            $label = mb_strtolower(trim((string) $type->label));
            if ($label !== '' && preg_match('/(^|[^\pL])'.preg_quote($label, '/').'($|[^\pL])/u', $name) === 1) {
                return (string) $type->id;
            }
        }

        return null;
    }

    /** meta.unit of the pricing unit of the lot (hour, place, flat), null without one. */
    public static function unit(CommitmentLot $lot): ?string
    {
        $unit = $lot->pricing_unit_id === null ? null : data_get(ReferenceItem::query()->find($lot->pricing_unit_id, ['id', 'meta'])?->meta, 'unit');

        return is_string($unit) ? $unit : null;
    }

    /**
     * The amount a funding of $trainees trainees planned $minutes in all
     * gets from the lot: hour → minutes × price / 60, place → price ×
     * trainees; null (typed) for a flat lot or one without a price.
     */
    public static function amountCents(CommitmentLot $lot, ?string $unit, int $minutes, int $trainees): ?int
    {
        $price = $lot->unitPriceCents();

        return match (true) {
            $price === null => null,
            $unit === 'hour' => BigDecimal::of($price)->multipliedBy($minutes)->dividedBy(60, 0, RoundingMode::HALF_UP)->toInt(),
            $unit === 'place' => $price * $trainees,
            default => null,
        };
    }

    /**
     * @param  array<string, mixed>  $data  funding_type_id, agreement_number, amount (French, when the lot gives none)
     * @return int the number of fundings created
     *
     * @throws ValidationException
     */
    public function fund(CommitmentLot $lot, string $sessionId, array $data, User $by): int
    {
        if (! CommitmentSessionLink::query()->where('lot_id', $lot->id)->where('training_session_id', $sessionId)->exists()) {
            throw new NotFoundHttpException;
        }
        $agreement = trim((string) ($data['agreement_number'] ?? ''));
        if (mb_strlen($agreement) > 100) {
            throw ValidationException::withMessages(['agreement_number' => 'Le n° de convention ne doit pas dépasser 100 caractères.']);
        }
        if (! is_string($data['funding_type_id'] ?? null) || $data['funding_type_id'] === ''
            || ! ReferenceItem::query()->where('list', ReferenceList::FundingType->value)->where('is_active', true)->whereKey($data['funding_type_id'])->exists()) {
            throw ValidationException::withMessages(['funding_type_id' => 'Choisissez le type de financement.']);
        }

        $plan = self::plan($lot, $sessionId, $by);
        if ($plan['targets'] === []) {
            throw ValidationException::withMessages(['session_id' => self::NOTHING]);
        }
        $typed = null;
        if ($plan['needs_amount']) {
            $normalised = ($data['amount'] ?? null) === null || $data['amount'] === '' ? null : Money::normalise($data['amount']);
            if ($normalised === null || ! is_numeric($normalised)) {
                throw ValidationException::withMessages(['amount' => 'Indiquez le montant HT de chaque financement (ex. 2 100,50).']);
            }
            $typed = Money::cents($normalised);
        }
        $buyer = (string) $lot->commitment()->value('buyer_organisation_id');

        return DB::transaction(function () use ($plan, $typed, $buyer, $data, $agreement, $lot, $by): int {
            $targets = array_map(fn (array $t) => [...$t, 'amount_cents' => $t['amount_cents'] ?? (int) $typed], $plan['targets']);
            $ids = SessionFundings::create($targets, $buyer, ['funding_type_id' => $data['funding_type_id'], 'agreement_number' => $agreement === '' ? null : $agreement]);
            foreach ($ids as $id) {
                CommitmentFundingLink::query()->create(['lot_id' => $lot->id, 'funding_id' => $id, 'created_by' => $by->getKey()]);
            }

            return count($ids);
        });
    }
}
