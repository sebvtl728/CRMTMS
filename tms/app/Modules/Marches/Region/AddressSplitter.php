<?php

namespace App\Modules\Marches\Region;

use Illuminate\Support\Str;

/**
 * Splits the free address of a person into the columns of the Région import
 * (number, extension, street type, label), as a proposal the user checks.
 * Only an address starting with a number (1 to 5 digits) is split; anything
 * else stays whole in the label.
 */
final class AddressSplitter
{
    /** Usual abbreviations of street types => label of the Région list. */
    private const ABBREVIATIONS = [
        'av' => 'avenue', 'bd' => 'boulevard', 'bld' => 'boulevard', 'ch' => 'chemin', 'che' => 'chemin', 'imp' => 'impasse',
        'pl' => 'place', 'rte' => 'route', 'all' => 'allee', 'sq' => 'square', 'fg' => 'faubourg', 'qu' => 'quai', 'crs' => 'cours',
    ];

    /** A letter glued to the number => extension. */
    private const GLUED = ['b' => 'bis', 't' => 'ter', 'q' => 'quater'];

    /**
     * @param  array<string, string>  $extensions  id => label of the Région extensions
     * @param  array<string, string>  $streetTypes  id => label of the Région street types
     * @return array{street_number: ?string, street_extension_id: ?string, street_type_id: ?string, street_label: ?string, address_complement: ?string}
     */
    public static function split(?string $line1, ?string $line2, array $extensions, array $streetTypes): array
    {
        $line1 = trim((string) preg_replace('/\s+/u', ' ', (string) $line1));
        $complement = trim((string) $line2);
        $out = ['street_number' => null, 'street_extension_id' => null, 'street_type_id' => null, 'street_label' => $line1 === '' ? null : $line1, 'address_complement' => $complement === '' ? null : $complement];
        if (preg_match('/^(\d{1,5})([a-zA-Z])?(?:,?\s+(.*))?$/u', $line1, $m) !== 1) {
            return $out;
        }
        $extensionIds = self::byLabel($extensions);
        $glued = isset($m[2]) && $m[2] !== '' ? (self::GLUED[strtolower($m[2])] ?? null) : null;
        if (isset($m[2]) && $m[2] !== '' && ($glued === null || ! isset($extensionIds[$glued]))) {
            return $out; // « 12A rue… »: not a Région extension, kept whole
        }
        $out['street_number'] = $m[1];
        $out['street_extension_id'] = $glued === null ? null : $extensionIds[$glued];
        $words = ($m[3] ?? '') === '' ? [] : explode(' ', $m[3]);

        if ($out['street_extension_id'] === null && $words !== [] && isset($extensionIds[self::key($words[0])])) {
            $out['street_extension_id'] = $extensionIds[self::key(array_shift($words))];
        }

        $typeIds = self::byLabel($streetTypes);
        for ($n = min(4, count($words)); $n >= 1; $n--) {
            $key = self::key(implode(' ', array_slice($words, 0, $n)));
            $key = $n === 1 ? (self::ABBREVIATIONS[$key] ?? $key) : $key;
            if (isset($typeIds[$key])) {
                $out['street_type_id'] = $typeIds[$key];
                $words = array_slice($words, $n);
                break;
            }
        }
        $label = trim(implode(' ', $words));
        $out['street_label'] = $label === '' ? null : $label;

        return $out;
    }

    /**
     * @param  array<string, string>  $items
     * @return array<string, string> normalised label => id
     */
    private static function byLabel(array $items): array
    {
        $out = [];
        foreach ($items as $id => $label) {
            $out[self::key($label)] ??= (string) $id;
        }

        return $out;
    }

    /** Lower case, without accents nor trailing dot. */
    private static function key(string $value): string
    {
        return rtrim(Str::lower(Str::ascii(trim($value))), '.');
    }
}
