<?php

namespace App\Modules\Core\Identity;

/**
 * French social security number (NIR / NIA): 13 characters, optionally followed
 * by its 2-digit key. Corsica writes its department 2A / 2B.
 */
final class Nir
{
    private const PATTERN = '/^[1-478]\d{4}(\d{2}|2A|2B)\d{6}$/';

    /** The 13 characters of a valid NIR (key checked when given), null otherwise. */
    public static function parse(?string $input): ?string
    {
        $value = strtoupper((string) preg_replace('/[\s.\-]/u', '', (string) $input));
        if (strlen($value) === 15) {
            [$value, $key] = [substr($value, 0, 13), substr($value, 13)];
            if (preg_match(self::PATTERN, $value) !== 1 || self::key($value) !== $key) {
                return null;
            }
        }

        return preg_match(self::PATTERN, $value) === 1 ? $value : null;
    }

    /** The 2-digit key: 97 - (number mod 97), 2A counted as 19 and 2B as 18. */
    public static function key(string $nir): string
    {
        $digits = str_replace(['2A', '2B'], ['19', '18'], strtoupper($nir));

        return str_pad((string) (97 - ((int) $digits % 97)), 2, '0', STR_PAD_LEFT);
    }

    /** Sex and birth year shown, the rest hidden, key shown: « 1 85 ** ** *** *** 91 ». */
    public static function mask(string $nir): string
    {
        return $nir[0].' '.substr($nir, 1, 2).' ** ** *** *** '.self::key($nir);
    }
}
