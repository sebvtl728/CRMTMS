<?php

namespace App\Modules\Crm\Partners;

use App\Modules\Core\Users\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * The one source of the partner sales: list, totals, export, dashboard card,
 * home block and fiche block (same scope, same filters). The period is the
 * day of the training (performed_on, Paris days).
 */
final class PartnerSaleListQuery
{
    private const KEYS = ['direction', 'invoiced_by', 'partner', 'organisation', 'person', 'offer', 'das', 'responsible'];

    /**
     * @param  array<string, mixed>  $input
     * @return array{from: string, to: string, direction: ?string, invoiced_by: ?string, partner: ?string, organisation: ?string, person: ?string, offer: ?string, das: ?string, responsible: ?string}
     */
    public static function filters(array $input): array
    {
        $now = CarbonImmutable::now('Europe/Paris');
        $date = fn (string $key, CarbonImmutable $default): string => is_string($input[$key] ?? null) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $input[$key]) === 1
            ? $input[$key] : $default->toDateString();
        $filters = ['from' => $date('from', $now->startOfMonth()), 'to' => $date('to', $now->endOfMonth())];
        foreach (self::KEYS as $key) {
            $value = $input[$key] ?? null;
            $filters[$key] = is_string($value) && $value !== '' ? $value : null;
        }
        foreach (['direction' => [PartnerOffer::SUBCONTRACTING, PartnerOffer::RESALE], 'invoiced_by' => [PartnerOffer::US, PartnerOffer::PARTNER]] as $key => $allowed) {
            if (! in_array($filters[$key], $allowed, true)) {
                $filters[$key] = null;
            }
        }

        /** @var array{from: string, to: string, direction: ?string, invoiced_by: ?string, partner: ?string, organisation: ?string, person: ?string, offer: ?string, das: ?string, responsible: ?string} $filters */
        return $filters;
    }

    /**
     * @param  array{from: string, to: string, direction: ?string, invoiced_by?: ?string, partner: ?string, organisation: ?string, person: ?string, offer: ?string, das: ?string, responsible: ?string}  $f
     * @return Builder<PartnerSale>
     */
    public static function build(array $f, User $user): Builder
    {
        $uuid = fn (?string $v): ?string => $v !== null && preg_match('/^[0-9a-f-]{36}$/i', $v) === 1 ? $v : null;

        return PartnerVisibility::sales(PartnerSale::query(), $user)
            ->whereBetween('partner_sales.performed_on', [$f['from'], $f['to']])
            ->when($f['direction'], fn (Builder $q, string $v) => $q->where('partner_sales.direction', $v))
            ->when($f['invoiced_by'] ?? null, fn (Builder $q, string $v) => $q->where('partner_sales.invoiced_by', $v))
            ->when($uuid($f['partner']), fn (Builder $q, string $v) => $q->whereIn('partner_sales.partner_offer_id', PartnerOffer::withTrashed()->select('id')->where('organisation_id', $v)))
            ->when($uuid($f['organisation']), fn (Builder $q, string $v) => $q->where('partner_sales.organisation_id', $v))
            ->when($uuid($f['person']), fn (Builder $q, string $v) => $q->where('partner_sales.person_id', $v))
            ->when($uuid($f['offer']), fn (Builder $q, string $v) => $q->where('partner_sales.partner_offer_id', $v))
            ->when($uuid($f['das']), fn (Builder $q, string $v) => $q->where('partner_sales.das_id', $v))
            ->when($uuid($f['responsible']), fn (Builder $q, string $v) => $q->where('partner_sales.responsible_user_id', $v))
            ->orderByDesc('partner_sales.performed_on')->orderByDesc('partner_sales.id');
    }

    /**
     * Sums of the sales of $query, in one query.
     *
     * @param  Builder<PartnerSale>  $query
     * @return array{count: int, sale_cents: int, share_cents: int, fees_cents: int, margin_cents: int, us_margin_cents: int, partner_margin_cents: int}
     */
    public static function totals(Builder $query): array
    {
        $sql = PartnerMargin::sql();
        $row = (clone $query)->reorder()->toBase()->selectRaw(implode(', ', [
            'count(*) as count',
            "coalesce(sum({$sql['sale']}), 0) as sale_cents",
            "coalesce(sum({$sql['share']}), 0) as share_cents",
            'coalesce(sum(partner_sales.fees_cents), 0) as fees_cents',
            "coalesce(sum({$sql['margin']}), 0) as margin_cents",
            "coalesce(sum(case when partner_sales.invoiced_by = 'us' then {$sql['margin']} else 0 end), 0) as us_margin_cents",
            "coalesce(sum(case when partner_sales.invoiced_by = 'partner' then {$sql['margin']} else 0 end), 0) as partner_margin_cents",
        ]))->first();

        return [
            'count' => (int) ($row->count ?? 0),
            'sale_cents' => (int) ($row->sale_cents ?? 0),
            'share_cents' => (int) ($row->share_cents ?? 0),
            'fees_cents' => (int) ($row->fees_cents ?? 0),
            'margin_cents' => (int) ($row->margin_cents ?? 0),
            'us_margin_cents' => (int) ($row->us_margin_cents ?? 0),
            'partner_margin_cents' => (int) ($row->partner_margin_cents ?? 0),
        ];
    }

    /**
     * Margin by partner (name => cents), biggest first.
     *
     * @param  Builder<PartnerSale>  $query
     * @return list<array{label: string, value: int}>
     */
    public static function byPartner(Builder $query): array
    {
        $sql = PartnerMargin::sql();
        $rows = (clone $query)->reorder()->toBase()
            ->join('partner_offers', 'partner_offers.id', '=', 'partner_sales.partner_offer_id')
            ->join('organisations', 'organisations.id', '=', 'partner_offers.organisation_id')
            ->groupBy('organisations.name')
            ->selectRaw("organisations.name as label, sum({$sql['margin']}) as value")
            ->orderByDesc('value')->orderBy('organisations.name')->get();

        return $rows->map(fn ($r) => ['label' => (string) $r->label, 'value' => (int) $r->value])->values()->all();
    }

    /**
     * Margin by offer id, in one query.
     *
     * @param  Builder<PartnerSale>  $query
     * @return array<string, int>
     */
    public static function byOffer(Builder $query): array
    {
        $sql = PartnerMargin::sql();

        return (clone $query)->reorder()->toBase()->groupBy('partner_sales.partner_offer_id')
            ->selectRaw("partner_sales.partner_offer_id as id, sum({$sql['margin']}) as value")->get()
            ->mapWithKeys(fn ($r) => [(string) $r->id => (int) $r->value])->all();
    }

    /** Relations a row needs (batch loading). */
    public const WITH = ['offer.partner:id,name', 'offer.unit:id,label', 'organisation:id,name', 'person:id,first_name,last_name', 'das:id,label', 'responsible:id,name'];

    /**
     * @param  Builder<PartnerSale>  $query
     * @return list<array<string, mixed>>
     */
    public static function rows(Builder $query, ?int $limit = null): array
    {
        return (clone $query)->with(self::WITH)->when($limit, fn (Builder $q, int $l) => $q->limit($l))->get()
            ->map(fn (PartnerSale $s) => self::row($s))->all();
    }

    /** @return array<string, mixed> */
    public static function row(PartnerSale $s): array
    {
        $offer = $s->offer;

        return [
            'id' => $s->id,
            'performed_on' => $s->performed_on->toDateString(),
            'direction' => $s->direction,
            'invoiced_by' => $s->invoiced_by,
            'partner_offer_id' => $s->partner_offer_id,
            'partner' => $offer?->partner?->name,
            'label' => $offer?->label,
            'unit' => $offer?->unit?->label,
            'organisation_id' => $s->organisation_id,
            'person_id' => $s->person_id,
            'client' => data_get($s, 'organisation.name') ?? ($s->person === null ? null : trim($s->person->first_name.' '.$s->person->last_name)),
            'das_id' => $s->das_id,
            'das' => $s->das?->label,
            'responsible' => $s->responsible?->name,
            'responsible_user_id' => $s->responsible_user_id,
            'quantity' => (string) $s->quantity,
            'unit_price_cents' => $s->unit_price_cents,
            'share_mode' => $s->share_mode,
            'share_amount_cents' => $s->share_amount_cents,
            'share_rate_bp' => $s->share_rate_bp,
            'fees_cents' => $s->fees_cents,
            'actual_reference' => $s->actual_reference,
            'notes' => $s->notes,
            ...PartnerMargin::forSale($s),
        ];
    }
}
