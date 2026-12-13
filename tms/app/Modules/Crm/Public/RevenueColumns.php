<?php

namespace App\Modules\Crm\Public;

use App\Modules\Core\Users\User;
use Closure;

/**
 * Columns another module adds to the « Chiffre d'affaires » page next to the
 * signed revenue (Finance: « Facturé »), with plain values only: the
 * period's first and last Paris days (Y-m-d) in, cents by DAS id out (the
 * key '' holds what has no DAS) and a link. A column is shown to who holds
 * its permission.
 */
final class RevenueColumns
{
    /** @var array<string, array{label: string, permission: string, compute: Closure(User, string, string): array<string, int>, url: Closure(string, string): ?string}> */
    private static array $columns = [];

    /**
     * @param  Closure(User, string, string): array<string, int>  $compute
     * @param  Closure(string, string): ?string  $url
     */
    public static function register(string $key, string $label, string $permission, Closure $compute, Closure $url): void
    {
        self::$columns[$key] = ['label' => $label, 'permission' => $permission, 'compute' => $compute, 'url' => $url];
    }

    /**
     * The columns $user may see, for the period [$from, $to].
     *
     * @return list<array{key: string, label: string, url: string|null, values: array<string, int>, total: int}>
     */
    public static function for(User $user, string $from, string $to): array
    {
        $out = [];
        foreach (self::$columns as $key => $column) {
            if (! $user->can($column['permission'])) {
                continue;
            }
            $values = ($column['compute'])($user, $from, $to);
            $out[] = ['key' => $key, 'label' => $column['label'], 'url' => ($column['url'])($from, $to), 'values' => $values, 'total' => array_sum($values)];
        }

        return $out;
    }
}
