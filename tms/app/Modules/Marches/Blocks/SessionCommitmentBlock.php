<?php

namespace App\Modules\Marches\Blocks;

use App\Modules\Core\References\ReferenceItem;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Core\Users\User;
use App\Modules\Crm\Public\Fiches;
use App\Modules\Crm\Public\Funders;
use App\Modules\Marches\Commitments\CommitmentLot;
use App\Modules\Marches\Commitments\CommitmentSessionLink;
use App\Modules\Marches\Commitments\PublicCommitment;
use App\Modules\Marches\Consumption\Consumption;
use App\Modules\Marches\Consumption\Labels;
use App\Modules\Marches\Links\SessionFunding;
use App\Modules\Marches\Links\SessionLinks;
use App\Modules\Marches\MarchesVisibility;
use App\Modules\Marches\Money;
use App\Modules\Marches\Orders\OrderSessions;
use App\Modules\Marches\Permissions;
use App\Modules\Marches\Places\PlaceCounts;
use App\Modules\Marches\SessionLots\SessionDues;
use App\Modules\Sessions\Public\SessionLookup;

/**
 * « Marché public » on the page of a session: the lot it is filed under and
 * its places, or the lots it could be filed under (marches.manage).
 */
final class SessionCommitmentBlock
{
    /** @return array{title: string, component: string, props: array<string, mixed>}|null */
    public static function for(string $sessionId, User $viewer): ?array
    {
        if (! $viewer->can(Permissions::VIEW)) {
            return null;
        }
        $session = SessionLookup::many([$sessionId])[$sessionId] ?? null;
        if ($session === null) {
            return null;
        }
        $lot = app(SessionLinks::class)->lotsOf([$sessionId])[$sessionId] ?? null;
        $linked = null;
        if ($lot !== null) {
            $links = CommitmentSessionLink::query()->where('training_session_id', $sessionId)->pluck('region_action_number', 'training_session_id');
            $commitment = $lot->commitment()->first();
            $visible = $commitment !== null && MarchesVisibility::allows($viewer, Permissions::VIEW, $commitment);
            $linked = [
                'lot_id' => $lot->id,
                'commitment_id' => $lot->commitment_id,
                'commitment_title' => $visible ? $commitment->title : 'Marché hors de votre périmètre',
                'label' => $visible ? LotChoices::label($commitment->title, $commitment->reference, $lot) : null,
                'counts' => PlaceCounts::forLots([$lot->id])[$lot->id],
                'funding_state' => $state = PlaceCounts::inSessions([$lot->id])[$lot->id][$sessionId] ?? ['held' => 0, 'funded' => 0],
                'unfunded' => $state['held'] - $state['funded'],
                'can_open' => $visible,
                'order' => $visible ? self::order($commitment, $sessionId) : null,
                'can_detach' => $visible && MarchesVisibility::allows($viewer, Permissions::MANAGE, $commitment),
                'region_export' => $visible && (bool) $commitment->region_export,
                'region_action_number' => $visible ? $links[$sessionId] ?? null : null,
                // A « session » lot funds no trainee (spec 2026-12-15): what the session owes instead.
                'funding_plan' => $visible && $lot->unit() !== 'session' && MarchesVisibility::allows($viewer, Permissions::MANAGE, $commitment) ? self::fundingPlan($lot, $sessionId, $viewer) : null,
                'session_due' => $visible ? self::sessionDue($lot, $sessionId) : null,
            ];
        }
        $choices = $linked === null ? LotChoices::for($viewer, null, $session['training_id']) : [];
        if ($linked === null && $choices === []) {
            return null;
        }

        return [
            'title' => 'Marché public',
            'component' => 'marches.session',
            'props' => [
                'session_id' => $sessionId,
                'linked' => $linked,
                'choices' => $choices,
                'can_manage' => $viewer->can(Permissions::MANAGE),
            ],
        ];
    }

    /**
     * What « Financer les stagiaires par ce marché » would do (SessionFunding::plan), and the funding types to choose from.
     *
     * @return array{trainees: int, amount: ?string, needs_amount: bool, out_of_reach: int, types: list<array{id: string, label: string}>, funding_type_id: ?string}
     */
    private static function fundingPlan(CommitmentLot $lot, string $sessionId, User $viewer): array
    {
        $plan = SessionFunding::plan($lot, $sessionId, $viewer);
        $buyer = (string) $lot->commitment()->value('buyer_organisation_id');

        return [
            'trainees' => $plan['trainees'],
            'amount' => $plan['amount_cents'] === null ? null : Money::display($plan['amount_cents']),
            'needs_amount' => $plan['needs_amount'],
            'out_of_reach' => $plan['out_of_reach'],
            'types' => ReferenceItem::options(ReferenceList::FundingType)->map(fn (ReferenceItem $i) => ['id' => $i->id, 'label' => $i->label])->values()->all(),
            'funding_type_id' => SessionFunding::fundingTypeOf($buyer, app(Funders::class)->find($buyer)['name'] ?? ''),
        ];
    }

    /**
     * What a session of a « session » lot owes: « Forfait dû : 16 000,00 € »
     * or « Indemnité due : 1 600,00 € »; null otherwise.
     *
     * @return array{state: string, label: string}|null
     */
    private static function sessionDue(CommitmentLot $lot, string $sessionId): ?array
    {
        $due = SessionDues::forLots([$lot->id])[$lot->id][$sessionId] ?? null;

        return match ($due['state'] ?? null) {
            'due' => ['state' => 'due', 'label' => 'Forfait dû'.($lot->unitPriceCents() === null ? '' : ' : '.Money::display($lot->unitPriceCents()))],
            'cancellation' => ['state' => 'cancellation', 'label' => 'Indemnité due : '.Money::display((int) SessionDues::indemnityCents($lot))],
            default => null,
        };
    }

    /**
     * The order of the session, with what it orders and what is consumed.
     *
     * @return array{number: string, bill_to: ?string, sessions_label: ?string, ordered: array{places: ?string, hours: ?string, amount: ?string}, consumed: array{places: ?string, hours: ?string, amount: ?string}}|null
     */
    private static function order(PublicCommitment $commitment, string $sessionId): ?array
    {
        $order = OrderSessions::orderOfSessions([$sessionId])[$sessionId] ?? null;
        if ($order === null || $order->commitment_id !== $commitment->id) {
            return null;
        }
        $consumed = Consumption::forCommitments([$commitment->id])[$commitment->id]['orders'][$order->id];

        return [
            'number' => $order->number,
            'bill_to' => $order->bill_to_organisation_id === null ? null : (app(Fiches::class)->organisationLabels([$order->bill_to_organisation_id])[$order->bill_to_organisation_id]['label'] ?? null),
            'sessions_label' => isset($consumed['sessions']) ? Labels::sessions($consumed['sessions']) : null,
            'ordered' => Labels::of(['places' => $order->places, 'minutes' => $order->orderedMinutes(), 'amount_cents' => $order->amount === null ? null : Money::cents($order->amount)]),
            'consumed' => Labels::of($consumed),
        ];
    }
}
