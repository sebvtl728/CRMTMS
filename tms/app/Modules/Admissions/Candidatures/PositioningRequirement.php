<?php

namespace App\Modules\Admissions\Candidatures;

use App\Modules\Catalogue\Trainings;
use Illuminate\Database\Eloquent\Builder;

/**
 * Whether a candidature goes through the positioning test: its own switch
 * (positioning_required) when set, else its training's « Test de
 * positionnement » (Trainings), else yes (no training chosen yet).
 */
final class PositioningRequirement
{
    public static function for(Candidature $candidature): bool
    {
        if ($candidature->positioning_required !== null) {
            return $candidature->positioning_required;
        }
        if ($candidature->training_id === null) {
            return true;
        }

        return ! app(Trainings::class)->withoutPositioningTest()->where('id', $candidature->training_id)->exists();
    }

    /**
     * The candidatures that go through the test, in SQL (same rule as for()).
     *
     * @param  Builder<Candidature>  $query
     * @return Builder<Candidature>
     */
    public static function scope(Builder $query): Builder
    {
        return $query->where(fn (Builder $q) => $q->where('candidatures.positioning_required', true)
            ->orWhere(fn (Builder $q) => $q->whereNull('candidatures.positioning_required')
                ->where(fn (Builder $q) => $q->whereNull('candidatures.training_id')
                    ->orWhereNotIn('candidatures.training_id', app(Trainings::class)->withoutPositioningTest()))));
    }
}
