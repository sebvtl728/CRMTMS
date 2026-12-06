<?php

namespace App\Modules\Catalogue\Trash;

use App\Exceptions\UserFacingHttpException;
use App\Modules\Catalogue\Brochures\Brochure;
use App\Modules\Catalogue\Training;
use App\Modules\Core\Trash\TrashRetention;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * The single restore door of the catalogue types (spec 2026-12-06 § 6.2).
 * A training comes back with its brochure links (kept while it was in the
 * trash), unless a live training took its code or its import identifier.
 * Nothing of the catalogue is ever purged: a sent brochure version stays
 * downloadable.
 */
final class CatalogueRestorer
{
    public const ALREADY = 'Cet élément a déjà été restauré.';

    public const CLASH = 'Impossible de restaurer : une autre formation active entre en conflit avec celle-ci.';

    public function training(string $id): string
    {
        return DB::transaction(function () use ($id): string {
            $training = Training::withTrashed()->lockForUpdate()->findOrFail($id);
            if (! $training->trashed()) {
                throw new UserFacingHttpException(409, self::ALREADY);
            }
            TrashRetention::assertRestorable($training->getAttribute('deleted_at'));
            if ($training->code !== null && Training::query()->where('code', $training->code)->exists()) {
                throw new UserFacingHttpException(409, "Une autre formation utilise déjà le code « {$training->code} ».");
            }
            if ($training->source_system !== null && $training->source_id !== null
                && Training::query()->where('source_system', $training->source_system)->where('source_id', $training->source_id)->exists()) {
                throw new UserFacingHttpException(409, "Une autre formation vient déjà du même import (identifiant « {$training->source_id} »).");
            }
            try {
                $training->restore();
            } catch (UniqueConstraintViolationException) {
                throw new UserFacingHttpException(409, self::CLASH);
            }

            return route('catalogue.show', $training->id);
        });
    }

    public function brochure(string $id): string
    {
        DB::transaction(function () use ($id): void {
            $brochure = Brochure::withTrashed()->lockForUpdate()->findOrFail($id);
            if (! $brochure->trashed()) {
                throw new UserFacingHttpException(409, self::ALREADY);
            }
            TrashRetention::assertRestorable($brochure->getAttribute('deleted_at'));
            $brochure->restore();
        });

        return route('catalogue.brochures.index');
    }
}
