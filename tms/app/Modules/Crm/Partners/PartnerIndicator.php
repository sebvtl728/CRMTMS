<?php

namespace App\Modules\Crm\Partners;

use App\Modules\Core\Users\User;
use App\Modules\Crm\Dashboard\DashboardFilters;
use App\Modules\Crm\Dashboard\Indicator;
use App\Modules\Crm\Dashboard\Indicators\BaseIndicator;
use App\Modules\Crm\Dashboard\IndicatorValue;
use App\Modules\Crm\Permissions;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Builder;

/**
 * « CA partenaires » (tab Mois / direction): the margin of the partner sales
 * of the period. A margin, not a turnover to add to « CA signé ».
 */
final class PartnerIndicator extends BaseIndicator
{
    public static function make(): self
    {
        return new self('crm.partner_margin', Indicator::MONTH, 'CA partenaires',
            'Marge des mouvements partenaires de la période (prix de vente − part du partenaire − frais), par date de formation ; à ne pas ajouter au CA signé',
            Permissions::PARTNERS_VIEW);
    }

    public function value(DashboardFilters $filters, User $user): IndicatorValue
    {
        $query = self::query($filters, $user);
        $totals = PartnerSaleListQuery::totals($query);
        $rows = array_slice(PartnerSaleListQuery::byPartner($query), 0, 8);
        $euros = fn (int $cents): string => number_format((float) (string) BigDecimal::ofUnscaledValue($cents, 2), 0, ',', "\u{202f}").' €';

        return new IndicatorValue($totals['margin_cents'], IndicatorValue::CENTS, $rows,
            note: $totals['count'] === 0 ? null : "Dont {$euros($totals['us_margin_cents'])} facturés par l'organisme et {$euros($totals['partner_margin_cents'])} par les partenaires");
    }

    public function detailUrl(DashboardFilters $filters): ?string
    {
        return route('crm.partners.index', ['from' => $filters->start()->toDateString(), 'to' => $filters->end()->toDateString(), 'das' => $filters->das]);
    }

    /** @return Builder<PartnerSale> */
    private static function query(DashboardFilters $f, User $user): Builder
    {
        $filters = PartnerSaleListQuery::filters(['from' => $f->start()->toDateString(), 'to' => $f->end()->toDateString(), 'das' => $f->das, 'responsible' => $f->responsible]);
        $query = PartnerSaleListQuery::build($filters, $user);

        return match ($f->target) {
            'organisation' => $query->whereNotNull('partner_sales.organisation_id'),
            'person' => $query->whereNotNull('partner_sales.person_id'),
            default => $query,
        };
    }
}
