<?php

use App\Modules\Connectors\Opco\Data\InvoiceLinePayload;
use App\Modules\Connectors\Opco\Data\InvoicePayload;
use App\Modules\Connectors\Opco\Data\InvoiceStateRow;
use App\Modules\Connectors\Opco\Data\OpcoDossier;
use App\Modules\Connectors\Opco\OpcoAmount;
use App\Modules\Connectors\Opco\OpcoDossierState;
use App\Modules\Connectors\Opco\OpcoInvoiceState;

it('converts the API decimals to cents without rounding', function () {
    expect(OpcoAmount::cents(1000.5))->toBe(100050)->and(OpcoAmount::cents('0'))->toBe(0)
        ->and(fn () => OpcoAmount::cents(10.005))->toThrow(InvalidArgumentException::class)
        ->and(OpcoAmount::decimal(100050))->toBe('1000.50')
        ->and(OpcoAmount::decimal(-5))->toBe('-0.05');
});

it('reads a v2 dossier of the specification', function () {
    $d = OpcoDossier::fromApi(opcoFixture('dossier-v2'));
    expect($d->numeroExterne)->toBe('2020-CAPP-0001')->and($d->numeroInterne)->toBe('12345')->and($d->numeroDeca)->toBe('0102030405')
        ->and($d->etat)->toBe('TRANSMIS')->and($d->engagementCents)->toBe(100050)
        ->and($d->apprentice)->toBe(['last_name' => 'EXEMPLE', 'usage_name' => null, 'first_name' => 'Camille', 'birth_date' => '2004-03-15'])
        ->and($d->employerSiret)->toBe('32077251001525')->and($d->contractStartsOn)->toBe('2021-02-01')->and($d->contractEndsOn)->toBe('2023-01-31')
        ->and($d->instalments)->toHaveCount(2)
        ->and($d->instalments[0]->totalCents)->toBe(100050)->and($d->instalments[0]->pendingCents)->toBe(100050)
        ->and($d->instalments[0]->opensOn)->toBe('2021-02-01')->and($d->instalments[0]->siretCfa)->toBe('98765432400019')
        ->and($d->instalments[1]->numero)->toBe(2)
        ->and($d->annexFees)->toContain(['nature' => 'MOBILITE', 'total_cents' => 45000]);
});

it('keeps an empty codification as an empty string', fn () => expect(OpcoDossier::fromApi(opcoFixture('dossier-v2'))->instalments[0]->codification)->toBe(''));

it('reads the invoice states of the specification', function () {
    $row = InvoiceStateRow::fromApi(opcoFixture('factures-etats')['factures'][0]);
    expect($row->numeroInterneFacture)->toBe('455545')->and($row->referenceFactureCfa)->toBe('FAC-202107150102')
        ->and($row->amountCents)->toBe(650000)->and($row->etat)->toBe('REGLE')
        ->and($row->referenceVirement)->toBe('VIR-2024124578')->and($row->paidOn)->toBe('2023-01-02');
});

it('writes the invoice amounts as JSON numbers with two decimals, never floats', function () {
    $json = (new InvoicePayload('FAC-2027-00001', '2027-03-01T00:00:00+01:00', 100050, '98765432400019', 'FR7630001007941234567890185', [new InvoiceLinePayload('2020-CAPP-0001', '0102030405', 1, '', 'PEDAGOGIE', 1, 100050)]))->toJson();
    expect($json)->toContain('"montantTotal":1000.50')->toContain('"montant":1000.50')->toContain('"codificationEcheance":""')->toContain('"quantite":1')
        ->toContain('"numero":"FAC-2027-00001"')->toContain('"siretEmetteur":"98765432400019"');
});

it('labels every state in French and leaves an unknown one to the caller', function () {
    expect(OpcoDossierState::from('RUTPURE')->label())->toBe('Rompu')->and(OpcoDossierState::tryFrom('NOUVEAU'))->toBeNull()
        ->and(OpcoInvoiceState::from('REGLE')->label())->toBe('Réglée');
});
