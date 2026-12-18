<?php

use App\Modules\Opco\Linking\OpcoMatcher;

$opco = ['last_name' => 'MARTIN', 'usage_name' => null, 'first_name' => 'Léa', 'birth_date' => '2005-04-02', 'employer_siret' => '32077251001525', 'starts_on' => '2027-01-04'];
$a = ['funding_id' => 'a', 'last_name' => 'Martin', 'first_name' => 'Lea', 'birth_date' => '2005-04-02', 'employer_siret' => '320 772 510 01525', 'starts_on' => '2027-01-04'];

it('links exactly one candidate on name, first name, birth date, employer SIRET and start date', function () use ($opco, $a) {
    $b = [...$a, 'funding_id' => 'b', 'birth_date' => '2005-04-03'];
    expect(OpcoMatcher::match($opco, [$a, $b]))->toBe('a');
});

it('accepts the usage name and ignores accents, case and punctuation', function () use ($opco, $a) {
    $c = [...$a, 'last_name' => 'Lefèvre-Martin'];
    expect(OpcoMatcher::match([...$opco, 'last_name' => 'DUPONT', 'usage_name' => 'LEFEVRE MARTIN'], [$c]))->toBe('a');
});

it('links nothing on zero or several candidates, nor on a missing value', function () use ($opco, $a) {
    expect(OpcoMatcher::match($opco, []))->toBeNull()
        ->and(OpcoMatcher::match($opco, [$a, [...$a, 'funding_id' => 'bis']]))->toBeNull()
        ->and(OpcoMatcher::match($opco, [[...$a, 'birth_date' => null]]))->toBeNull()
        ->and(OpcoMatcher::match([...$opco, 'employer_siret' => null], [[...$a, 'employer_siret' => null]]))->toBeNull()
        ->and(OpcoMatcher::match($opco, [[...$a, 'starts_on' => '2027-01-05']]))->toBeNull();
});
