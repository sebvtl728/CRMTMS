<?php

namespace App\Modules\Crm\Quotes;

use Brick\Math\BigDecimal;

/**
 * The modules of a quote line (quote_lines.modules): every module of its
 * training, in the catalogue order, with the hours typed for the quote
 * (« 3.50 ») or null. The catalogue durations are never copied: the quote
 * only shows what the user typed. The quantity and price of the line do
 * not follow these hours. A module the user chose not to print carries
 * « hidden » (absent: printed, as on every line written before the choice
 * existed); its hours still count in the total.
 *
 * @phpstan-type LineModules list<array{module_id: string, title: string, hours: ?string, hidden?: bool}>
 */
final class QuoteLineModules
{
    /**
     * The modules to store: the catalogue's (id, title), with the typed
     * hours and the hidden ones by module id (unknown ids ignored); null
     * without module.
     *
     * @param  list<array{id: string, title: string, duration_hours?: ?string}>  $catalogue
     * @param  array<string, ?string>  $hours  decimal strings (« 3.5 »), validated
     * @param  list<string>  $hidden  ids of the modules not to print
     * @return LineModules|null
     */
    public static function freeze(array $catalogue, array $hours, array $hidden = []): ?array
    {
        if ($catalogue === []) {
            return null;
        }

        return array_map(function (array $m) use ($hours, $hidden): array {
            $typed = $hours[$m['id']] ?? null;

            return [
                'module_id' => $m['id'],
                'title' => $m['title'],
                'hours' => $typed === null || $typed === '' ? null : (string) BigDecimal::of($typed)->toScale(2),
                ...(in_array($m['id'], $hidden, true) ? ['hidden' => true] : []),
            ];
        }, $catalogue);
    }

    /**
     * Ids of the modules not printed (the form's hidden_modules).
     *
     * @param  LineModules|null  $modules
     * @return list<string>
     */
    public static function hidden(?array $modules): array
    {
        return array_column(array_filter($modules ?? [], fn (array $m) => $m['hidden'] ?? false), 'module_id');
    }

    /**
     * The modules printed on the quote.
     *
     * @param  LineModules|null  $modules
     * @return LineModules
     */
    public static function printed(?array $modules): array
    {
        return array_values(array_filter($modules ?? [], fn (array $m) => ! ($m['hidden'] ?? false)));
    }

    /**
     * The typed hours by module id (the form's module_hours).
     *
     * @param  LineModules|null  $modules
     * @return array<string, string>
     */
    public static function hours(?array $modules): array
    {
        $out = [];
        foreach ($modules ?? [] as $m) {
            if ($m['hours'] !== null) {
                $out[$m['module_id']] = $m['hours'];
            }
        }

        return $out;
    }

    /**
     * Sum of the typed hours (« 5.50 »), null when none is typed.
     *
     * @param  LineModules|null  $modules
     */
    public static function total(?array $modules): ?string
    {
        $typed = self::hours($modules);
        if ($typed === []) {
            return null;
        }

        return (string) array_reduce($typed, fn (BigDecimal $sum, string $h) => $sum->plus($h), BigDecimal::zero())->toScale(2);
    }
}
