<?php

namespace App\Modules\Crm\Partners;

use App\Modules\Core\Users\User;
use App\Modules\Crm\Permissions;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;

/**
 * « Partenaire » tab of an entreprise holding a partner offer: its offers and
 * the margin of the last 12 months (within the viewer's scope).
 */
final class PartnerFicheBlock
{
    /** @return array{title: string, empty: string, rows: list<array<string, mixed>>, action: array{label: string, href: string}|null}|null */
    public static function for(string $organisationId, User $viewer): ?array
    {
        if (! $viewer->can(Permissions::PARTNERS_VIEW)) {
            return null;
        }
        $offers = PartnerOffer::query()->with('unit:id,label')->where('organisation_id', $organisationId)
            ->orderByRaw('archived_at is not null')->orderBy('label')->get();
        if ($offers->isEmpty()) {
            return null;
        }
        $day = CarbonImmutable::now('Europe/Paris');
        $base = PartnerSaleListQuery::filters(['from' => $day->subMonths(12)->toDateString(), 'to' => $day->toDateString()]);
        $margins = [];
        foreach (PartnerSaleListQuery::byOffer(PartnerSaleListQuery::build([...$base, 'partner' => $organisationId], $viewer)) as $id => $cents) {
            $margins[$id] = $cents;
        }
        $euros = fn (int $cents): string => number_format((float) (string) BigDecimal::ofUnscaledValue($cents, 2), 2, ',', "\u{202f}").' €';

        return [
            'title' => 'Partenaire',
            'empty' => 'Aucune formation partenaire.',
            'rows' => $offers->map(fn (PartnerOffer $o) => [
                'id' => $o->id,
                'title' => $o->label,
                'subtitle' => ($o->direction === PartnerOffer::RESALE ? 'Revente' : 'Sous-traitance').' · '.$euros($o->unit_price_cents).($o->unit ? ' / '.mb_strtolower($o->unit->label) : ''),
                'meta' => 'Marge sur 12 mois : '.$euros($margins[$o->id] ?? 0),
                'badge' => $o->archived_at === null ? null : 'Archivée',
                'href' => route('crm.partners.index', ['offer' => $o->id, 'from' => $base['from'], 'to' => $base['to']]),
            ])->values()->all(),
            'action' => null,
        ];
    }
}
