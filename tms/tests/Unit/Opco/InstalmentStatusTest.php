<?php

use App\Modules\Opco\Billing\InstalmentStatus;

/** @return array<string, mixed> */
function inst(string $opens = '2027-01-05', int $paid = 0, int $pending = 0, ?string $portal = null): array
{
    return ['opens_on' => $opens, 'paid_cents' => $paid, 'pending_cents' => $pending, 'portal_billed_at' => $portal];
}

it('never proposes an instalment opened before the switch date', function () {
    expect(InstalmentStatus::of(inst(opens: '2026-12-01'), '2027-01-01', '2027-02-01', null, null))->toBe(InstalmentStatus::BEFORE_SWITCH);
});

it('reads an instalment paid or in instruction at the OPCO as billed outside Octopus', function () {
    expect(InstalmentStatus::of(inst(paid: 100), '2027-01-01', '2027-02-01', null, null))->toBe(InstalmentStatus::OUTSIDE)
        ->and(InstalmentStatus::of(inst(pending: 100), '2027-01-01', '2027-02-01', null, null))->toBe(InstalmentStatus::OUTSIDE);
});

it('keeps our transmitted instalment out of the outside-billed state', function () {
    expect(InstalmentStatus::of(inst(pending: 250000), '2027-01-01', '2027-02-01', ['status' => 'validated', 'net_ht_cents' => 250000], ['status' => 'sent', 'etat' => 'TRANSMIS']))->toBe(InstalmentStatus::TRANSMITTED)
        ->and(InstalmentStatus::of(inst(paid: 250000), '2027-01-01', '2027-02-01', ['status' => 'sent', 'net_ht_cents' => 250000], ['status' => 'sent', 'etat' => 'REGLE']))->toBe(InstalmentStatus::PAID)
        ->and(InstalmentStatus::of(inst(), '2027-01-01', '2027-02-01', ['status' => 'validated', 'net_ht_cents' => 250000], null))->toBe(InstalmentStatus::INVOICED);
});

it('tells open, upcoming, drafted and marked instalments apart', function () {
    expect(InstalmentStatus::of(inst(), '2027-01-01', '2027-02-01', null, null))->toBe(InstalmentStatus::OPEN)
        ->and(InstalmentStatus::of(inst(opens: '2027-03-01'), '2027-01-01', '2027-02-01', null, null))->toBe(InstalmentStatus::UPCOMING)
        ->and(InstalmentStatus::of(inst(), '2027-01-01', '2027-02-01', ['status' => 'draft', 'net_ht_cents' => 1], null))->toBe(InstalmentStatus::DRAFTED)
        ->and(InstalmentStatus::of(inst(portal: '2027-01-06 10:00'), '2027-01-01', '2027-02-01', null, null))->toBe(InstalmentStatus::PORTAL)
        ->and(InstalmentStatus::of(inst(), '2027-01-01', '2027-02-01', ['status' => 'validated', 'net_ht_cents' => 0], null))->toBe(InstalmentStatus::OPEN)
        ->and(InstalmentStatus::labels()[InstalmentStatus::BEFORE_SWITCH])->toBe('Facturée hors Octopus (bascule)');
});
