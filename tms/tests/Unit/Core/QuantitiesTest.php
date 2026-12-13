<?php

use App\Modules\Core\Documents\Quantities;

it('writes a quantity in French without useless decimals', function () {
    expect(Quantities::number('2.00'))->toBe('2')
        ->and(Quantities::number('1.50'))->toBe('1,5')
        ->and(Quantities::number('1200.00'))->toBe('1200')
        ->and(Quantities::number('3'))->toBe('3');
});

it('puts the unit of a line in the plural from two', function () {
    expect(Quantities::unit('stagiaire', '2.00'))->toBe('stagiaires')
        ->and(Quantities::unit('stagiaire', '1.00'))->toBe('stagiaire')
        ->and(Quantities::unit('jour', '1.50'))->toBe('jour')
        ->and(Quantities::unit('jour', '3'))->toBe('jours')
        ->and(Quantities::unit('heure', '14'))->toBe('heures')
        ->and(Quantities::unit('session', '2'))->toBe('sessions')
        ->and(Quantities::unit('forfait', '2'))->toBe('forfait')
        ->and(Quantities::unit('h', '7'))->toBe('h');
});
