<?php

namespace App\Modules\Sessions\Public;

use Closure;

/**
 * Defaults another module gives a new funding from its funder (Finance ›
 * Financeurs, spec 2026-11-30 § 3): whether the funder pays the organisme
 * directly. The Finance module registers one closure receiving entreprise
 * fiche ids and returning the defaults of those it knows; Sessions never
 * imports it. Only a new funding takes them, in the dialog: an existing
 * one is never changed.
 *
 * The registry lives in the application container: a fresh application
 * (each test) starts with only what the providers register.
 */
final class FunderDefaults
{
    /** @var array<string, Closure(list<string>|null): array<string, array{pays_directly: bool}>> */
    private array $sources = [];

    /**
     * @param  Closure(list<string>|null): array<string, array{pays_directly: bool}>  $source  null: every funder it knows
     */
    public static function register(string $key, Closure $source): void
    {
        self::registry()->sources[$key] = $source;
    }

    /**
     * The defaults of these fiches (null: of every funder known), keyed by
     * fiche id; a fiche without rules is left out.
     *
     * @param  list<string>|null  $organisationIds
     * @return array<string, array{pays_directly: bool}>
     */
    public static function for(?array $organisationIds = null): array
    {
        $defaults = [];
        foreach (self::registry()->sources as $source) {
            $defaults = [...$defaults, ...$source($organisationIds)];
        }

        return $defaults;
    }

    private static function registry(): self
    {
        $app = app();
        if (! $app->bound(self::class)) {
            $app->instance(self::class, new self);
        }

        /** @var self */
        return $app->make(self::class);
    }
}
