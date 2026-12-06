<?php

namespace App\Modules\Core\Trash;

use App\Exceptions\UserFacingHttpException;
use Carbon\CarbonImmutable;

/**
 * 12 months in the trash, counted from the deletion but never from before
 * the day the trash went live (SINCE): what was already trashed then gets
 * its full year (spec § 8 bis).
 */
final class TrashRetention
{
    public const SINCE = '2026-12-15';

    public const MONTHS = 12;

    /** Oldest deletion still in the trash at $now (rows deleted before it left the trash). */
    public static function notBefore(CarbonImmutable $now): CarbonImmutable
    {
        $limit = $now->subMonthsNoOverflow(self::MONTHS);

        return $limit->greaterThan(self::since()) ? $limit : CarbonImmutable::createFromTimestamp(0);
    }

    /** Day an item deleted at $deletedAt leaves the trash. */
    public const GONE = 'Cet élément a quitté la corbeille (plus de 12 mois) : il ne se restaure plus.';

    /** Refuses (409) the restore of a row trashed before the retention limit: it left the trash. */
    public static function assertRestorable(mixed $deletedAt): void
    {
        if ($deletedAt !== null && CarbonImmutable::parse($deletedAt)->lessThan(self::notBefore(CarbonImmutable::now()))) {
            throw new UserFacingHttpException(409, self::GONE);
        }
    }

    public static function expiresOn(CarbonImmutable $deletedAt): CarbonImmutable
    {
        return ($deletedAt->greaterThan(self::since()) ? $deletedAt : self::since())->addMonthsNoOverflow(self::MONTHS);
    }

    private static function since(): CarbonImmutable
    {
        return CarbonImmutable::parse(self::SINCE, config('app.timezone'));
    }
}
