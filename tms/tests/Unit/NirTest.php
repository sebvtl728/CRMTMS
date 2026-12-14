<?php

use App\Modules\Core\Identity\Nir;

it('parses a NIR with spaces and returns its 13 characters', function () {
    expect(Nir::parse('1 85 05 78 006 084'))->toBe('1850578006084');
});

it('checks the key of a 15 character NIR', function () {
    expect(Nir::parse('185057800608491'))->toBe('1850578006084')
        ->and(Nir::parse('185057800608490'))->toBeNull();
});

it('accepts Corsica and computes its key', function () {
    expect(Nir::parse('290022A004123'))->toBe('290022A004123')
        ->and(Nir::key('290022A004123'))->toBe('04');
});

it('computes the key', function () {
    expect(Nir::key('1850578006084'))->toBe('91');
});

it('refuses an invalid first digit', function () {
    expect(Nir::parse('985057800608491'))->toBeNull()
        ->and(Nir::parse(null))->toBeNull()
        ->and(Nir::parse(''))->toBeNull();
});

it('masks a NIR', function () {
    expect(Nir::mask('1850578006084'))->toBe('1 85 ** ** *** *** 91');
});
