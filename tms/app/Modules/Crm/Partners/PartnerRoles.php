<?php

namespace App\Modules\Crm\Partners;

use App\Modules\Core\References\ReferenceItem;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Crm\Organisations\Organisation;
use Illuminate\Database\Eloquent\Builder;

/**
 * The partners of CRM › Partenaires: live entreprises holding an
 * organisation type flagged meta.partner (subcontractor | reseller), never
 * read by label or code.
 */
final class PartnerRoles
{
    public const SUBCONTRACTOR = 'subcontractor';

    public const RESELLER = 'reseller';

    /** @return list<string> */
    public static function organisationIds(?string $kind = null): array
    {
        return self::query($kind)->orderBy('organisations.name')->pluck('organisations.id')->all();
    }

    /** @return list<array{id: string, name: string, kinds: list<string>}> */
    public static function options(): array
    {
        $types = self::types();

        return self::query(null)->with('types:id')->orderBy('organisations.name')->get(['organisations.id', 'organisations.name'])
            ->map(fn (Organisation $o) => [
                'id' => $o->id,
                'name' => $o->name,
                'kinds' => $o->types->map(fn ($t) => $types[$t->id] ?? null)->filter()->unique()->values()->all(),
            ])->all();
    }

    /** @return array<string, string> type id => kind */
    public static function types(?string $kind = null): array
    {
        return ReferenceItem::query()->where('list', ReferenceList::OrganisationType)
            ->whereRaw("coalesce(meta->>'partner', '') <> ''")
            ->get(['id', 'meta'])
            ->mapWithKeys(fn (ReferenceItem $t) => [$t->id => (string) $t->meta['partner']])
            ->filter(fn (string $k) => $kind === null || $k === $kind)->all();
    }

    public static function isPartner(string $organisationId): bool
    {
        return self::query(null)->where('organisations.id', $organisationId)->exists();
    }

    /** @return Builder<Organisation> */
    private static function query(?string $kind): Builder
    {
        $ids = array_keys(self::types($kind));

        return Organisation::query()->whereHas('types', fn (Builder $q) => $q->whereIn('reference_items.id', $ids));
    }
}
