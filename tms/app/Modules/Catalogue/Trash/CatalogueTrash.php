<?php

namespace App\Modules\Catalogue\Trash;

use App\Modules\Catalogue\Brochures\Brochure;
use App\Modules\Catalogue\Training;
use App\Modules\Core\Trash\TrashQuery;
use App\Modules\Core\Trash\TrashRow;
use App\Modules\Core\Trash\TrashSource;
use App\Modules\Core\Trash\TrashSources;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * The catalogue types in the administrator's trash (spec 2026-12-06 § 6.3),
 * never purged.
 */
final class CatalogueTrash
{
    public static function register(): void
    {
        $restorer = fn () => app(CatalogueRestorer::class);

        TrashSources::register(new TrashSource('catalogue.training', 'Formation', (new Training)->getMorphClass(),
            self::trainings(...), fn (string $id) => $restorer()->training($id)));
        TrashSources::register(new TrashSource('catalogue.brochure', 'Document de la bibliothèque', (new Brochure)->getMorphClass(),
            self::brochures(...), fn (string $id) => $restorer()->brochure($id)));
    }

    /** @return list<TrashRow> */
    private static function trainings(TrashQuery $q): array
    {
        return $q->apply(Training::query()->when($q->search, fn (Builder $b, string $s) => $b->where(
            fn (Builder $w) => $w->where('title', 'ilike', self::like($s))->orWhere('code', 'ilike', self::like($s)))))->get()
            ->map(fn (Training $t) => new TrashRow($t->id, $t->title, CarbonImmutable::parse($t->deleted_at),
                $t->code, route('catalogue.show', $t->id)))->all();
    }

    /** @return list<TrashRow> */
    private static function brochures(TrashQuery $q): array
    {
        return $q->apply(Brochure::query()->when($q->search, fn (Builder $b, string $s) => $b->where('title', 'ilike', self::like($s))))->get()
            ->map(fn (Brochure $b) => new TrashRow($b->id, $b->title, CarbonImmutable::parse($b->deleted_at),
                Brochure::KINDS[$b->kind] ?? null))->all();
    }

    private static function like(string $search): string
    {
        return '%'.addcslashes($search, '%_\\').'%';
    }
}
