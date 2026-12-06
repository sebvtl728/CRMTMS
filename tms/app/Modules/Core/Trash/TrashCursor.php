<?php

namespace App\Modules\Core\Trash;

use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * Position in the merged trash list, ordered by (deleted_at desc, key desc,
 * id desc): sent to the browser as an opaque base64url JSON string; anything
 * that does not decode to a valid cursor is ignored (first page).
 */
final class TrashCursor
{
    public static function encode(CarbonImmutable $at, string $key, string $id): string
    {
        $json = json_encode(['at' => $at->utc()->format('Y-m-d\TH:i:s.u\Z'), 'key' => $key, 'id' => $id], JSON_THROW_ON_ERROR);

        return rtrim(strtr(base64_encode($json), '+/', '-_'), '=');
    }

    /** @return array{at: CarbonImmutable, key: string, id: string}|null */
    public static function decode(?string $value): ?array
    {
        if ($value === null || $value === '' || strlen($value) > 512 || preg_match('/^[A-Za-z0-9_-]+$/', $value) !== 1) {
            return null;
        }
        $json = base64_decode(strtr($value, '-_', '+/'), true);
        $data = is_string($json) ? json_decode($json, true) : null;
        if (! is_array($data)) {
            return null;
        }
        $at = $data['at'] ?? null;
        $key = $data['key'] ?? null;
        $id = $data['id'] ?? null;
        if (! is_string($at) || ! is_string($key) || ! is_string($id)
            || preg_match('/^[a-z][a-z0-9_.]{0,63}$/', $key) !== 1 || ! Str::isUuid($id)
            || preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(\.\d{1,6})?Z$/', $at) !== 1) {
            return null;
        }
        try {
            $instant = CarbonImmutable::parse($at, 'UTC');
        } catch (\Throwable) {
            return null;
        }

        return ['at' => $instant, 'key' => $key, 'id' => strtolower($id)];
    }
}
