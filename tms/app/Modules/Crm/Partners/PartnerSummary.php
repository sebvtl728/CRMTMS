<?php

namespace App\Modules\Crm\Partners;

use App\Modules\Core\Users\User;
use App\Modules\Crm\Permissions;
use Carbon\CarbonImmutable;

/** « Partenaires » block of the Accueil: the sales of the month and their margin. */
final class PartnerSummary
{
    /** @return array{count: int, sale_cents: int, margin_cents: int, url: string, latest: list<array<string, mixed>>}|null */
    public static function forMonth(User $user, CarbonImmutable $now): ?array
    {
        if (! $user->can(Permissions::PARTNERS_VIEW)) {
            return null;
        }
        $day = $now->setTimezone('Europe/Paris');
        $filters = PartnerSaleListQuery::filters(['from' => $day->startOfMonth()->toDateString(), 'to' => $day->endOfMonth()->toDateString()]);
        $query = PartnerSaleListQuery::build($filters, $user);
        $totals = PartnerSaleListQuery::totals($query);
        $latest = array_map(fn (array $r) => [
            'id' => $r['id'], 'performed_on' => $r['performed_on'], 'label' => $r['label'], 'partner' => $r['partner'],
            'client' => $r['client'], 'margin_cents' => $r['margin_cents'], 'actual' => $r['actual'],
        ], PartnerSaleListQuery::rows($query, 5));

        return ['count' => $totals['count'], 'sale_cents' => $totals['sale_cents'], 'margin_cents' => $totals['margin_cents'], 'url' => route('crm.partners.index'), 'latest' => $latest];
    }
}
