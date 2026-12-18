<?php

namespace App\Modules\Opco\Linking;

use App\Modules\Crm\Public\Funders;

/**
 * Pure: the funding a dossier of the OPCO stands for, when exactly one
 * candidate has the apprentice's name (or usage name), first name and birth
 * date, the employer's SIRET and the contract's start date. Names compared
 * accents, case and punctuation aside; a missing value never matches.
 */
final class OpcoMatcher
{
    /**
     * @param  array{last_name: ?string, usage_name: ?string, first_name: ?string, birth_date: ?string, employer_siret: ?string, starts_on: ?string}  $opco
     * @param  list<array{funding_id: string, last_name: ?string, first_name: ?string, birth_date: ?string, employer_siret: ?string, starts_on: ?string}>  $candidates
     */
    public static function match(array $opco, array $candidates): ?string
    {
        $key = fn (?string $s): string => Funders::comparable((string) $s);
        $digits = fn (?string $s): string => (string) preg_replace('/\D/', '', (string) $s);
        $names = array_values(array_filter([$key($opco['last_name']), $key($opco['usage_name'])], fn (string $n) => $n !== ''));
        $first = $key($opco['first_name']);
        $siret = $digits($opco['employer_siret']);
        if ($names === [] || $first === '' || $opco['birth_date'] === null || $siret === '' || $opco['starts_on'] === null) {
            return null;
        }
        $hits = array_values(array_filter($candidates, fn (array $c): bool => in_array($key($c['last_name']), $names, true)
            && $key($c['first_name']) === $first
            && $c['birth_date'] !== null && $c['birth_date'] === $opco['birth_date']
            && $digits($c['employer_siret']) === $siret
            && $c['starts_on'] !== null && $c['starts_on'] === $opco['starts_on']));

        return count($hits) === 1 ? $hits[0]['funding_id'] : null;
    }
}
