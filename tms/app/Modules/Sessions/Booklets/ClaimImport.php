<?php

namespace App\Modules\Sessions\Booklets;

use App\Modules\Core\Automation\AutomationSends;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Takes over the automatic sends already claimed by the apprenticeship
 * booklet (Admissions: subject = candidature, occurrence by month) under
 * the company page of their month (created empty when missing), so that
 * the company automation never sends a month's link or reminder twice.
 * Idempotent (AutomationSends::copy); the older claims stay.
 */
final class ClaimImport
{
    public const KINDS = [AutomationSends::BOOKLET, AutomationSends::BOOKLET_REMINDER];

    /**
     * @param  list<array{kind: string, month: string, occurrence: string, sent_at: mixed}>  $claims  occurrence as the follow-up booklet keys it (`trainee`, `<trainee|tutor>:<n>`)
     * @return int claims written
     */
    public static function run(string $dossierId, string $personId, array $claims): int
    {
        if (! Str::isUuid($dossierId) || ! Str::isUuid($personId) || $claims === []) {
            return 0;
        }

        return DB::transaction(function () use ($dossierId, $personId, $claims): int {
            $written = 0;
            foreach ($claims as $row) {
                if (! in_array($row['kind'], self::KINDS, true)) {
                    continue;
                }
                $page = PageImport::companyPage($dossierId, $personId, (string) $row['month']);
                $sentAt = $row['sent_at'] === null ? CarbonImmutable::now() : CarbonImmutable::parse($row['sent_at']);
                $written += AutomationSends::copy($row['kind'], $page->id, (string) $row['occurrence'], $sentAt) ? 1 : 0;
            }

            return $written;
        });
    }
}
