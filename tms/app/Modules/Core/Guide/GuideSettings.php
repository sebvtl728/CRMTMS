<?php

namespace App\Modules\Core\Guide;

use App\Modules\Core\Tenancy\Tenant;
use App\Modules\Core\Tenancy\TenantContext;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * The welcome text and the contact shown at the top of « Ma documentation »,
 * in tenants.settings['guide'], read again at each call (the tenant of the
 * context is kept in memory for a whole request or job).
 */
final class GuideSettings
{
    /** @return array{welcome: string, contact: string} */
    public static function get(): array
    {
        $settings = Tenant::query()->whereKey(app(TenantContext::class)->id())->first()->settings ?? [];

        return [
            'welcome' => self::text($settings, 'welcome'),
            'contact' => self::text($settings, 'contact'),
        ];
    }

    /**
     * Merges the given keys into the settings of the organisme.
     *
     * @param  array<string, mixed>  $values
     *
     * @throws ValidationException
     */
    public static function save(array $values): void
    {
        $data = Validator::make($values, [
            'welcome' => ['nullable', 'string', 'max:2000'],
            'contact' => ['nullable', 'string', 'max:300'],
        ], [
            'welcome.max' => '2 000 caractères au plus.',
            'contact.max' => '300 caractères au plus.',
            '*.string' => 'Valeur invalide.',
        ])->validate();
        $tenant = Tenant::query()->findOrFail(app(TenantContext::class)->id());
        $settings = $tenant->settings ?? [];
        foreach ($data as $key => $value) {
            $settings['guide'][$key] = (string) $value;
        }
        $tenant->forceFill(['settings' => $settings])->save();
    }

    /** @param  array<string, mixed>  $settings */
    private static function text(array $settings, string $key): string
    {
        $value = data_get($settings, 'guide.'.$key);

        return is_string($value) ? $value : '';
    }
}
