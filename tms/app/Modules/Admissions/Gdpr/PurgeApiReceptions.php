<?php

namespace App\Modules\Admissions\Gdpr;

use App\Modules\Admissions\ApiReceptions\ApiReception;
use Carbon\CarbonImmutable;

/**
 * Retention of what the external API received: a reception still « à
 * vérifier » six months after its arrival is discarded and its data erased
 * (the line, its date and key stay for the history).
 */
final class PurgeApiReceptions
{
    public const MONTHS = 6;

    public const REASON = 'Non traitée en 6 mois';

    /** @return int the receptions discarded in the current organisme */
    public function run(): int
    {
        return ApiReception::query()->where('status', ApiReception::PENDING)
            ->where('received_at', '<', CarbonImmutable::now('Europe/Paris')->subMonths(self::MONTHS))
            ->update(['status' => ApiReception::DISCARDED, 'data' => null, 'discard_reason' => self::REASON, 'reviewed_at' => CarbonImmutable::now(), 'updated_at' => CarbonImmutable::now()]);
    }
}
