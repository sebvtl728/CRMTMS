<?php

namespace App\Modules\Marches\Links;

use App\Modules\Core\Users\User;
use App\Modules\Crm\Public\Funders;
use App\Modules\Marches\Blocks\LotChoices;
use App\Modules\Marches\Commitments\CommitmentLot;
use App\Modules\Marches\MarchesVisibility;
use App\Modules\Marches\Permissions;
use Illuminate\Validation\ValidationException;

/**
 * « Financé par le marché » in « Inscrire des particuliers » (declared to
 * Sessions\Public\FundingProposals, spec 2026-12-13-inscription-marche-un-
 * geste): on a session filed under a lot of a commitment the user manages,
 * the buyer of the commitment at the price of the lot (rule of
 * SessionFunding::amountCents), with its funding type (SessionFunding::
 * fundingTypeOf), and the fundings created linked to the lot
 * (FundingLinks::attach) in the transaction of the enrolment.
 */
final class LotFundingProposal
{
    public const NAME = 'marches';

    /** @return array{label: string, funder_organisation_id: string, funder_label: string, funding_type_id: ?string, amount_cents: ?int}|null */
    public static function propose(string $sessionId, int $plannedMinutes, User $viewer): ?array
    {
        $lot = self::manageableLot($sessionId, $viewer);
        // A « session » lot is billed per session: nothing to fund.
        if ($lot === null || $lot->unit() === 'session') {
            return null;
        }
        $commitment = $lot->commitment;
        $buyer = (string) $commitment->buyer_organisation_id;
        $name = app(Funders::class)->find($buyer)['name'] ?? null;

        return [
            'label' => LotChoices::label($commitment->title, $commitment->reference, $lot),
            'funder_organisation_id' => $buyer,
            'funder_label' => $name ?? 'Acheteur du marché',
            'funding_type_id' => SessionFunding::fundingTypeOf($buyer, $name ?? ''),
            'amount_cents' => SessionFunding::amountCents($lot, SessionFunding::unit($lot), $plannedMinutes, 1),
        ];
    }

    /**
     * @param  list<string>  $fundingIds
     *
     * @throws ValidationException
     */
    public static function attach(string $sessionId, array $fundingIds, User $by): void
    {
        $lot = self::manageableLot($sessionId, $by)
            ?? throw ValidationException::withMessages(['proposal' => 'Cette session n\'est pas rattachée à un marché que vous gérez.']);
        foreach ($fundingIds as $id) {
            app(FundingLinks::class)->attach($lot, $id, $by);
        }
    }

    /** The lot the session is filed under, when $user may manage its commitment (marches.manage and its scope). */
    private static function manageableLot(string $sessionId, User $user): ?CommitmentLot
    {
        if (! $user->can(Permissions::MANAGE)) {
            return null;
        }
        $lot = app(SessionLinks::class)->lotsOf([$sessionId])[$sessionId] ?? null;
        $lot?->loadMissing('commitment');
        if ($lot === null || $lot->commitment === null || ! MarchesVisibility::allows($user, Permissions::MANAGE, $lot->commitment)) {
            return null;
        }

        return $lot;
    }
}
