<?php

namespace App\Modules\Core\Geo;

/**
 * Countries as the Région lists them: ISO 3166 numeric code on 3 digits.
 * A standard, not a business list: read from database/data/countries.json.
 */
final class Countries
{
    public const FRANCE = '250';

    /** European Union member states (France included). */
    public const EU = ['040', '056', '100', '191', '196', '203', '208', '233', '246', '250', '276', '300', '348', '372',
        '380', '428', '440', '442', '470', '528', '616', '620', '642', '703', '705', '724', '752'];

    /** @var array<string, string>|null code => label */
    private static ?array $labels = null;

    /** @return list<array{code: string, label: string}> sorted by label */
    public static function all(): array
    {
        $labels = self::labels();
        asort($labels, SORT_LOCALE_STRING);

        return array_map(fn ($code) => ['code' => (string) $code, 'label' => $labels[$code]], array_keys($labels));
    }

    public static function label(?string $code): ?string
    {
        return $code === null ? null : (self::labels()[$code] ?? null);
    }

    public static function exists(?string $code): bool
    {
        return $code !== null && isset(self::labels()[$code]);
    }

    /** Région nationality key: 1 France, 2 European Union, 3 other. */
    public static function nationalityKey(string $code): string
    {
        return match (true) {
            $code === self::FRANCE => '1',
            in_array($code, self::EU, true) => '2',
            default => '3',
        };
    }

    /** @return array<string, string> */
    private static function labels(): array
    {
        if (self::$labels === null) {
            /** @var list<array{0: string, 1: string}> $rows */
            $rows = json_decode((string) file_get_contents(database_path('data/countries.json')), true, flags: JSON_THROW_ON_ERROR);
            self::$labels = [];
            foreach ($rows as [$code, $label]) {
                self::$labels[$code] = $label;
            }
        }

        return self::$labels;
    }
}
