<?php

namespace App\Modules\Crm\Partners;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * The only calculation of CRM › Partenaires (spec 2026-12-23 § 5.4), in
 * integer cents, half up: sale = quantity × unit price; planned share =
 * quantity × amount, or sale × rate / 10 000; share = actual share once
 * known; margin = sale − share − fees; markup rate = margin / sale;
 * margin rate = margin / (share + fees). sql() gives the same amounts for
 * the sums (a test checks they agree).
 */
final class PartnerMargin
{
    /**
     * @return array{sale_cents: int, planned_share_cents: int, share_cents: int, planned_margin_cents: int, margin_cents: int, actual: bool, markup_rate: ?string, margin_rate: ?string}
     */
    public static function of(string $quantity, int $unitPriceCents, string $shareMode, ?int $shareAmountCents, ?int $shareRateBp, int $feesCents, ?int $actualShareCents): array
    {
        $qty = BigDecimal::of($quantity);
        $sale = $qty->multipliedBy($unitPriceCents)->toScale(0, RoundingMode::HALF_UP)->toInt();
        $planned = $shareMode === PartnerOffer::AMOUNT
            ? $qty->multipliedBy($shareAmountCents ?? 0)->toScale(0, RoundingMode::HALF_UP)->toInt()
            : BigDecimal::of($sale)->multipliedBy($shareRateBp ?? 0)->dividedBy(10000, 0, RoundingMode::HALF_UP)->toInt();
        $share = $actualShareCents ?? $planned;
        $margin = $sale - $share - $feesCents;

        return [
            'sale_cents' => $sale,
            'planned_share_cents' => $planned,
            'share_cents' => $share,
            'planned_margin_cents' => $sale - $planned - $feesCents,
            'margin_cents' => $margin,
            'actual' => $actualShareCents !== null,
            'markup_rate' => self::rate($margin, $sale),
            'margin_rate' => self::rate($margin, $share + $feesCents),
        ];
    }

    /**
     * @return array{sale_cents: int, planned_share_cents: int, share_cents: int, planned_margin_cents: int, margin_cents: int, actual: bool, markup_rate: ?string, margin_rate: ?string}
     */
    public static function forSale(PartnerSale $s): array
    {
        return self::of((string) $s->quantity, $s->unit_price_cents, $s->share_mode, $s->share_amount_cents, $s->share_rate_bp, $s->fees_cents, $s->actual_share_cents);
    }

    /**
     * SQL expressions (bigint cents) on the partner_sales table: sale, planned
     * share, share (actual once known) and margin.
     *
     * @return array{sale: string, planned_share: string, share: string, margin: string}
     */
    public static function sql(string $table = 'partner_sales'): array
    {
        $sale = "round({$table}.quantity * {$table}.unit_price_cents)";
        $planned = "(case when {$table}.share_mode = 'amount' then round({$table}.quantity * {$table}.share_amount_cents)"
            ." else round({$sale} * {$table}.share_rate_bp / 10000.0) end)";
        $share = "coalesce({$table}.actual_share_cents, {$planned})";

        return [
            'sale' => "{$sale}::bigint",
            'planned_share' => "{$planned}::bigint",
            'share' => "{$share}::bigint",
            'margin' => "({$sale} - {$share} - {$table}.fees_cents)::bigint",
        ];
    }

    /** A rate in percent with one decimal (« 33,3 »), null when the base is not positive. */
    public static function rate(int $part, int $base): ?string
    {
        if ($base <= 0) {
            return null;
        }

        return str_replace('.', ',', (string) BigDecimal::of($part)->multipliedBy(100)->dividedBy($base, 1, RoundingMode::HALF_UP));
    }
}
