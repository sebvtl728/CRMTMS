<?php

namespace App\Modules\Sessions\Booklets;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Takes over the company visits of the apprenticeship booklet (Admissions,
 * spec 2026-11-30 step 3), deleted ones included, with the same id, dates
 * and authors. Idempotent: a visit whose id is there already is skipped.
 */
final class VisitImport
{
    /**
     * @param  list<array{id: string, visited_on: string, points: ?string, trainer_user_id: ?string, created_by: ?string, updated_by: ?string, created_at: mixed, updated_at: mixed, deleted_at: mixed}>  $visits
     * @return int visits written
     */
    public static function run(string $dossierId, string $personId, array $visits): int
    {
        if (! Str::isUuid($dossierId) || ! Str::isUuid($personId) || $visits === []) {
            return 0;
        }
        $known = array_flip(FollowUpVisit::withTrashed()->whereIn('id', array_column($visits, 'id'))->pluck('id')->all());
        $visits = array_values(array_filter($visits, fn (array $v) => ! isset($known[$v['id']])));

        return DB::transaction(function () use ($dossierId, $personId, $visits): int {
            foreach ($visits as $row) {
                $created = self::stamp($row['created_at']) ?? CarbonImmutable::now();
                $visit = new FollowUpVisit;
                $visit->forceFill([
                    'id' => $row['id'],
                    'dossier_id' => $dossierId,
                    'person_id' => $personId,
                    'visited_on' => CarbonImmutable::parse($row['visited_on'])->toDateString(),
                    'points' => $row['points'],
                    'trainer_user_id' => $row['trainer_user_id'],
                    'created_by' => $row['created_by'],
                    'updated_by' => $row['updated_by'],
                    'created_at' => $created,
                    'updated_at' => self::stamp($row['updated_at']) ?? $created,
                    'deleted_at' => self::stamp($row['deleted_at']),
                ]);
                $visit->timestamps = false;
                $visit->save();
            }

            return count($visits);
        });
    }

    private static function stamp(mixed $value): ?CarbonImmutable
    {
        return $value === null ? null : CarbonImmutable::parse($value)->setTimezone((string) config('app.timezone'));
    }
}
