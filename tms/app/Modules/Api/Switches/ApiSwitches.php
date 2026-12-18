<?php

namespace App\Modules\Api\Switches;

use App\Modules\Api\Public\ApiFunctions;
use App\Modules\Core\Audit\AuditRecorder;
use App\Modules\Core\Tenancy\Tenant;
use App\Modules\Core\Tenancy\TenantContext;
use App\Modules\Core\Users\User;
use Illuminate\Support\Facades\DB;

/**
 * The functions switched on for the organisme (tenants.settings.api.functions,
 * all off by default) and the origin given to the candidatures received
 * (tenants.settings.api.origin_id). Read again on every call: switching a
 * function off closes it at once for every key.
 */
final class ApiSwitches
{
    public static function enabled(string $key): bool
    {
        return in_array($key, self::all(), true);
    }

    /** @return list<string> */
    public static function all(): array
    {
        $on = data_get(self::settings(), 'api.functions');

        return is_array($on) ? array_values(array_intersect(ApiFunctions::KEYS, $on)) : [];
    }

    public static function originId(): ?string
    {
        $id = data_get(self::settings(), 'api.origin_id');

        return is_string($id) && $id !== '' ? $id : null;
    }

    public static function set(string $key, bool $on, User $by): void
    {
        if (! in_array($key, ApiFunctions::KEYS, true)) {
            return;
        }
        self::write(function (array $settings) use ($key, $on): array {
            $current = data_get($settings, 'api.functions');
            $current = is_array($current) ? $current : [];
            $next = $on ? [...$current, $key] : array_diff($current, [$key]);
            data_set($settings, 'api.functions', array_values(array_intersect(ApiFunctions::KEYS, array_unique($next))));

            return $settings;
        }, $on ? 'api.function.enabled' : 'api.function.disabled', ['function' => $key], $by);
    }

    public static function setOrigin(?string $id, User $by): void
    {
        self::write(function (array $settings) use ($id): array {
            data_set($settings, 'api.origin_id', $id);

            return $settings;
        }, 'api.origin.updated', ['origin_id' => $id], $by);
    }

    /**
     * @param  callable(array<string, mixed>): array<string, mixed>  $change
     * @param  array<string, mixed>  $audit
     */
    private static function write(callable $change, string $event, array $audit, User $by): void
    {
        DB::transaction(function () use ($change, $event, $audit, $by): void {
            $tenant = Tenant::query()->whereKey(app(TenantContext::class)->id())->lockForUpdate()->firstOrFail();
            $tenant->forceFill(['settings' => $change($tenant->settings ?? [])])->save();
            app(AuditRecorder::class)->record($event, $tenant, [], $audit, $by);
        });
    }

    /** @return array<string, mixed> */
    private static function settings(): array
    {
        $settings = Tenant::query()->whereKey(app(TenantContext::class)->id())->value('settings');
        $settings = is_string($settings) ? json_decode($settings, true) : $settings;

        return is_array($settings) ? $settings : [];
    }
}
