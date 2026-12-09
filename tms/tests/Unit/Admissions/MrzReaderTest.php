<?php

use App\Modules\Admissions\InfoMeetings\IdScan\MrzReader;
use Carbon\CarbonImmutable;

$today = CarbonImmutable::parse('2026-12-09', 'Europe/Paris');

it('reads a passport (TD3)', function () use ($today) {
    expect(MrzReader::read([
        'P<UTOERIKSSON<<ANNA<MARIA<<<<<<<<<<<<<<<<<<<',
        'L898902C36UTO7408122F1204159ZE184226B<<<<<10',
    ], $today))->toBe(['civility' => 'Mme', 'first_name' => 'Anna Maria', 'last_name' => 'Eriksson', 'birth_date' => '1974-08-12']);
});

it('reads an identity card or a residence permit (TD1, three lines)', function () use ($today) {
    expect(MrzReader::read([
        'I<UTOD231458907<<<<<<<<<<<<<<<',
        '7408122F1204159UTO<<<<<<<<<<<6',
        'ERIKSSON<<ANNA<MARIA<<<<<<<<<<',
    ], $today))->toBe(['civility' => 'Mme', 'first_name' => 'Anna Maria', 'last_name' => 'Eriksson', 'birth_date' => '1974-08-12']);
});

it('reads a two-line card of 36 characters (TD2)', function () use ($today) {
    expect(MrzReader::read([
        'I<UTOERIKSSON<<ANNA<MARIA<<<<<<<<<<<',
        'D231458907UTO7408122F1204159<<<<<<<6',
    ], $today))->toBe(['civility' => 'Mme', 'first_name' => 'Anna Maria', 'last_name' => 'Eriksson', 'birth_date' => '1974-08-12']);
});

it('reads the former French identity card (first given name, hyphen kept)', function () use ($today) {
    expect(MrzReader::read([
        'IDFRADOUEL<<<<<<<<<<<<<<<<<<<<932013',
        '0506932020438CHRISTIANE<<NI2906209F3',
    ], $today))->toBe(['civility' => 'Mme', 'first_name' => 'Christiane', 'last_name' => 'Douel', 'birth_date' => '1929-06-20']);

    expect(MrzReader::read([
        'IDFRALE<GALL<<<<<<<<<<<<<<<<<<932013',
        '0506932020438JEAN<PIERRE<<<0506018M3',
    ], $today))->toBe(['civility' => 'M.', 'first_name' => 'Jean-Pierre', 'last_name' => 'Le Gall', 'birth_date' => '2005-06-01']);
});

it('finds the zone among other lines, with OCR spaces, a missing filler and letters in the date', function () use ($today) {
    expect(MrzReader::read([
        'REPUBLIQUE FRANCAISE',
        'PASSEPORT',
        'P<UTOERIKSSON<<ANNA<MARIA<<<<<<<<<<<<<<<<<',
        'L898902C36UTO74O8I22F1204159ZE184226B <<<<<10',
    ], $today))->toMatchArray(['last_name' => 'Eriksson', 'birth_date' => '1974-08-12']);
});

it('repairs the fillers Tesseract reads as K or L, and a line made too long by them', function () use ($today) {
    // As read in the browser from a printed passport zone.
    expect(MrzReader::read([
        'P<UTOERIKSSON<<ANNA<KMARIA<KLLLLLLLLLLLLLLLLLKL',
        'L898902C36UTO7408122F1204159ZE184226B<<<<<10',
    ], $today))->toBe(['civility' => 'Mme', 'first_name' => 'Anna Maria', 'last_name' => 'Eriksson', 'birth_date' => '1974-08-12']);
});

it('stops the given names at the fillers, whatever the OCR read after them', function () use ($today) {
    // As read by the OCR-B model on a photo of a passport.
    expect(MrzReader::read([
        'P<UTOERIKSSON<<ANNA<MARIA<<<<<<E<<<<<<KTS5<',
        'L898902C36UTO7408122F1204159ZE184226B<<<<<10',
    ], $today))->toMatchArray(['first_name' => 'Anna Maria', 'last_name' => 'Eriksson']);
});

it('reads a line whose first characters the OCR lost', function () use ($today) {
    // As read by the OCR-B model on photos: the start of the line is missing.
    expect(MrzReader::read([
        '<UTOERIKSSON<<ANNA<MARIA<<<<<<<<<<<<<<<<<<<',
        'B<OGUT07408122F12041592E184226B<<<<<10',
    ], $today))->toMatchArray(['last_name' => 'Eriksson', 'birth_date' => '1974-08-12'])
        ->and(MrzReader::read([
            'DFRADOUEL<<<<<<<<<<<<<<<<<<<<932013',
            'F932020438CHRISTIANE<<NI2906209F3',
        ], $today))->toBe(['civility' => 'Mme', 'first_name' => 'Christiane', 'last_name' => 'Douel', 'birth_date' => '1929-06-20']);
});

it('refuses a zone whose birth date fails its check digit, or nothing readable', function () use ($today) {
    expect(MrzReader::read([
        'P<UTOERIKSSON<<ANNA<MARIA<<<<<<<<<<<<<<<<<<<',
        'L898902C36UTO7408132F1204159ZE184226B<<<<<10',
    ], $today))->toBeNull()
        ->and(MrzReader::read(['BONJOUR', ''], $today))->toBeNull()
        ->and(MrzReader::read([], $today))->toBeNull()
        // A 31st of February passing its check digit is still no date.
        ->and(MrzReader::read(['P<UTOERIKSSON<<ANNA<<<<<<<<<<<<<<<<<<<<<<<<<', 'L898902C36UTO7402315F1204159ZE184226B<<<<<10'], $today))->toBeNull();
});

it('leaves the civility empty for an unspecified sex', function () use ($today) {
    expect(MrzReader::read([
        'P<UTOERIKSSON<<ANNA<MARIA<<<<<<<<<<<<<<<<<<<',
        'L898902C36UTO7408122<1204159ZE184226B<<<<<10',
    ], $today)['civility'])->toBeNull();
});
