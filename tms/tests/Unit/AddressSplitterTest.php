<?php

use App\Modules\Marches\Region\AddressSplitter;

function asSplit(?string $line1, ?string $line2 = null): array
{
    return AddressSplitter::split($line1, $line2,
        ['e2' => 'bis', 'e3' => 'ter', 'e4' => 'quater'],
        ['t1' => 'allée', 't2' => 'avenue', 't3' => 'boulevard', 't17' => 'rue', 't10' => 'lieu-dit', 't24' => 'zone industrielle'],
    );
}

it('splits a number, its extension, the street type and the label', function () {
    expect(asSplit('12 bis rue de la Paix'))->toBe(['street_number' => '12', 'street_extension_id' => 'e2', 'street_type_id' => 't17', 'street_label' => 'de la Paix', 'address_complement' => null]);
});

it('reads the abbreviations of street types', function () {
    expect(asSplit('3 bd Victor Hugo'))->toBe(['street_number' => '3', 'street_extension_id' => null, 'street_type_id' => 't3', 'street_label' => 'Victor Hugo', 'address_complement' => null])
        ->and(asSplit('5 av. Foch')['street_type_id'])->toBe('t2')
        ->and(asSplit('8 ZONE INDUSTRIELLE Nord')['street_type_id'])->toBe('t24');
});

it('reads an extension glued to the number, whatever the case and accents', function () {
    expect(asSplit('7T AVENUE DES ÉTATS-UNIS'))->toBe(['street_number' => '7', 'street_extension_id' => 'e3', 'street_type_id' => 't2', 'street_label' => 'DES ÉTATS-UNIS', 'address_complement' => null])
        ->and(asSplit('4 ALLEE des Tilleuls')['street_type_id'])->toBe('t1');
});

it('keeps an address without number as the label', function () {
    expect(asSplit('Lieu-dit La Forge'))->toBe(['street_number' => null, 'street_extension_id' => null, 'street_type_id' => null, 'street_label' => 'Lieu-dit La Forge', 'address_complement' => null])
        ->and(asSplit('123456 rue X'))->toBe(['street_number' => null, 'street_extension_id' => null, 'street_type_id' => null, 'street_label' => '123456 rue X', 'address_complement' => null]);
});

it('puts the second line in the complement', function () {
    expect(asSplit('12 rue de la Paix', 'Bât. C')['address_complement'])->toBe('Bât. C')
        ->and(asSplit(null, null))->toBe(['street_number' => null, 'street_extension_id' => null, 'street_type_id' => null, 'street_label' => null, 'address_complement' => null]);
});
