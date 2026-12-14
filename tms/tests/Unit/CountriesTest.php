<?php

use App\Modules\Core\Geo\Countries;

it('lists the 191 countries of the Région list', function () {
    expect(Countries::all())->toHaveCount(191)
        ->and(Countries::label('250'))->toBe('France');
});

it('maps a country to its Région nationality key', function () {
    expect(Countries::nationalityKey('250'))->toBe('1')
        ->and(Countries::nationalityKey('276'))->toBe('2')
        ->and(Countries::nationalityKey('004'))->toBe('3');
});

it('knows which codes exist', function () {
    expect(Countries::exists('999'))->toBeFalse()
        ->and(Countries::exists(null))->toBeFalse();
    foreach (Countries::EU as $code) {
        expect(Countries::exists($code))->toBeTrue($code);
    }
});
