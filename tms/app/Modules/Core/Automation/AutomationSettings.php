<?php

namespace App\Modules\Core\Automation;

use App\Modules\Core\Tenancy\Tenant;
use App\Modules\Core\Tenancy\TenantContext;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * The automation settings of the organisme, in tenants.settings['automation']
 * (2026-11-22), read again at each call (the tenant of the context is kept in
 * memory for a whole request or job).
 */
final class AutomationSettings
{
    public const DEFAULTS = [
        'convocation_days' => 7,
        'day_before' => true,
        'signature_reminder_days' => 3,
        'signature_reminder_max' => 2,
        'certificates' => false,
        'convention_on_quote' => false,
        'booklet' => false,
        'placement_booklet' => false,
        'signing_open' => true,
        'todo_digest' => true,
    ];

    public const MAX_DAYS = 30;

    public const MAX_REMINDERS = 5;

    public static function convocationDays(): int
    {
        return self::int('convocation_days', self::MAX_DAYS);
    }

    public static function dayBefore(): bool
    {
        $value = data_get(self::settings(), 'automation.day_before');

        return is_bool($value) ? $value : self::DEFAULTS['day_before'];
    }

    /** Certificates (completion, realisation) issued and sent once the month of the last day is closed: off by default. */
    public static function certificates(): bool
    {
        $value = data_get(self::settings(), 'automation.certificates');

        return is_bool($value) ? $value : self::DEFAULTS['certificates'];
    }

    /** The convention issued and sent for signature when a dossier is created from a signed quote: off by default. */
    public static function conventionOnQuote(): bool
    {
        $value = data_get(self::settings(), 'automation.convention_on_quote');

        return is_bool($value) ? $value : self::DEFAULTS['convention_on_quote'];
    }

    /** The apprenticeship booklet: monthly link to the apprentice and reminders (Admissions): off by default. */
    public static function booklet(): bool
    {
        $value = data_get(self::settings(), 'automation.booklet');

        return is_bool($value) ? $value : self::DEFAULTS['booklet'];
    }

    /** The placement booklet (Sessions): link to the trainee on his last day of placement at 13:30, reminders: off by default. */
    public static function placementBooklet(): bool
    {
        $value = data_get(self::settings(), 'automation.placement_booklet');

        return is_bool($value) ? $value : self::DEFAULTS['placement_booklet'];
    }

    /** The online signing of each half-day with a séance opened every morning (2026-11-30): on by default. */
    public static function signingOpen(): bool
    {
        $value = data_get(self::settings(), 'automation.signing_open');

        return is_bool($value) ? $value : self::DEFAULTS['signing_open'];
    }

    /** The morning digest of « À traiter » by e-mail, Monday to Friday (2026-12-01): on by default. */
    public static function todoDigest(): bool
    {
        $value = data_get(self::settings(), 'automation.todo_digest');

        return is_bool($value) ? $value : self::DEFAULTS['todo_digest'];
    }

    public static function signatureReminderDays(): int
    {
        return self::int('signature_reminder_days', self::MAX_DAYS);
    }

    public static function signatureReminderMax(): int
    {
        return self::int('signature_reminder_max', self::MAX_REMINDERS);
    }

    /** @return array{convocation_days: int, day_before: bool, signature_reminder_days: int, signature_reminder_max: int, certificates: bool, convention_on_quote: bool, booklet: bool, placement_booklet: bool, signing_open: bool, todo_digest: bool} */
    public static function all(): array
    {
        return [
            'convocation_days' => self::convocationDays(),
            'day_before' => self::dayBefore(),
            'signature_reminder_days' => self::signatureReminderDays(),
            'signature_reminder_max' => self::signatureReminderMax(),
            'certificates' => self::certificates(),
            'convention_on_quote' => self::conventionOnQuote(),
            'booklet' => self::booklet(),
            'placement_booklet' => self::placementBooklet(),
            'signing_open' => self::signingOpen(),
            'todo_digest' => self::todoDigest(),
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
            'convocation_days' => ['sometimes', 'integer', 'min:0', 'max:'.self::MAX_DAYS],
            'day_before' => ['sometimes', 'boolean'],
            'signature_reminder_days' => ['sometimes', 'integer', 'min:0', 'max:'.self::MAX_DAYS],
            'signature_reminder_max' => ['sometimes', 'integer', 'min:1', 'max:'.self::MAX_REMINDERS],
            'certificates' => ['sometimes', 'boolean'],
            'convention_on_quote' => ['sometimes', 'boolean'],
            'booklet' => ['sometimes', 'boolean'],
            'placement_booklet' => ['sometimes', 'boolean'],
            'signing_open' => ['sometimes', 'boolean'],
            'todo_digest' => ['sometimes', 'boolean'],
        ], [
            '*.integer' => 'Indiquez un nombre entier.',
            '*.min' => 'Indiquez un nombre positif.',
            'convocation_days.max' => self::MAX_DAYS.' jours au plus.',
            'signature_reminder_days.max' => self::MAX_DAYS.' jours au plus.',
            'signature_reminder_max.min' => 'Au moins une relance.',
            'signature_reminder_max.max' => self::MAX_REMINDERS.' relances au plus.',
            '*.boolean' => 'Valeur invalide.',
        ])->validate();
        $tenant = Tenant::query()->findOrFail(app(TenantContext::class)->id());
        $settings = $tenant->settings ?? [];
        foreach ($data as $key => $value) {
            $settings['automation'][$key] = is_bool(self::DEFAULTS[$key]) ? (bool) $value : (int) $value;
        }
        $tenant->forceFill(['settings' => $settings])->save();
    }

    private static function int(string $key, int $max): int
    {
        $value = data_get(self::settings(), 'automation.'.$key);
        $min = $key === 'signature_reminder_max' ? 1 : 0;

        return is_int($value) && $value >= $min && $value <= $max ? $value : self::DEFAULTS[$key];
    }

    /** @return array<string, mixed> */
    private static function settings(): array
    {
        return Tenant::query()->whereKey(app(TenantContext::class)->id())->first()->settings ?? [];
    }
}
