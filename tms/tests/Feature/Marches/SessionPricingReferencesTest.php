<?php

use App\Modules\Core\References\ReferenceItem;
use App\Modules\Core\References\ReferenceList;

require_once __DIR__.'/Support/marches.php';

beforeEach(fn () => mkSetUp());

function spMigration(): object
{
    return require database_path('migrations/2027_02_23_000001_seed_session_pricing_and_billable_cancel_reason.php');
}

it('seeds the session pricing unit and a billable cancel reason', function () {
    expect(crmItem(ReferenceList::PricingUnit, 'Session (forfait)')->meta)->toBe(['unit' => 'session'])
        ->and(crmItem(ReferenceList::PricingUnit, 'Session (forfait)')->code)->toBe('session-forfait')
        ->and(crmItem(ReferenceList::CancelReason, 'Annulée par le commanditaire')->meta)->toBe(['billable_cancellation' => true]);
});

it('adds them to an existing organisme once, and no reason when one is already ticked', function () {
    ReferenceItem::query()->where('list', ReferenceList::PricingUnit)->where('code', 'session-forfait')->forceDelete();
    ReferenceItem::query()->where('list', ReferenceList::CancelReason)->where('code', 'annulee-par-le-commanditaire')->forceDelete();

    spMigration()->up();
    spMigration()->up();

    expect(ReferenceItem::query()->where('list', ReferenceList::PricingUnit)->where('code', 'session-forfait')->count())->toBe(1)
        ->and(crmItem(ReferenceList::PricingUnit, 'Session (forfait)')->meta)->toBe(['unit' => 'session'])
        ->and(ReferenceItem::query()->where('list', ReferenceList::CancelReason)->where('code', 'annulee-par-le-commanditaire')->count())->toBe(1)
        ->and(crmItem(ReferenceList::CancelReason, 'Annulée par le commanditaire')->meta)->toBe(['billable_cancellation' => true]);

    // A reason already ticked by the organisme: nothing added.
    ReferenceItem::query()->where('list', ReferenceList::CancelReason)->where('code', 'annulee-par-le-commanditaire')->forceDelete();
    crmItem(ReferenceList::CancelReason, 'Demande du client')->update(['meta' => ['billable_cancellation' => true]]);
    spMigration()->up();

    expect(ReferenceItem::query()->where('list', ReferenceList::CancelReason)->where('code', 'annulee-par-le-commanditaire')->exists())->toBeFalse();
});

it('ticks and unticks the billable cancellation flag of a cancel reason only', function () {
    $reason = crmItem(ReferenceList::CancelReason, 'Demande du client');
    $abandon = crmItem(ReferenceList::AbandonReason, 'Démission');
    $this->actingAs(admin(twoFactor: true));

    $this->putJson("/admin/references/cancel_reason/{$reason->id}", ['label' => 'Demande du client', 'is_active' => true, 'meta' => ['billable_cancellation' => true]])->assertRedirect();
    expect($reason->fresh()->meta)->toBe(['billable_cancellation' => true]);

    $this->putJson("/admin/references/cancel_reason/{$reason->id}", ['label' => 'Demande du client', 'is_active' => true, 'meta' => ['billable_cancellation' => false]])->assertRedirect();
    expect($reason->fresh()->meta['billable_cancellation'] ?? null)->toBeNull();

    $this->putJson("/admin/references/abandon_reason/{$abandon->id}", ['label' => 'Démission', 'is_active' => true, 'meta' => ['billable_cancellation' => true]])->assertRedirect();
    expect($abandon->fresh()->meta['billable_cancellation'] ?? null)->toBeNull();
});
