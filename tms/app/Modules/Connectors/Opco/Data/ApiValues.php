<?php

namespace App\Modules\Connectors\Opco\Data;

use Carbon\CarbonImmutable;

/** Readers of the loose JSON values of the OPCO API. */
final class ApiValues
{
    public static function string(mixed $value): ?string
    {
        if (! is_scalar($value)) {
            return null;
        }
        $text = trim((string) $value);

        return $text === '' ? null : $text;
    }

    /** The Paris day of an API date or date-time (null when absent or unreadable). */
    public static function day(mixed $value): ?string
    {
        $text = self::string($value);
        if ($text === null) {
            return null;
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $text) === 1) {
            return $text;
        }
        try {
            return CarbonImmutable::parse($text)->setTimezone('Europe/Paris')->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @return array<string, mixed>
     */
    public static function map(mixed $value): array
    {
        return is_array($value) ? $value : [];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function list(mixed $value): array
    {
        return is_array($value) ? array_values(array_filter($value, 'is_array')) : [];
    }
}
