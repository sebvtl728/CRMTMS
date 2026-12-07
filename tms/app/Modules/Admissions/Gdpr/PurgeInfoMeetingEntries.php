<?php

namespace App\Modules\Admissions\Gdpr;

use App\Modules\Admissions\InfoMeetings\InfoMeeting;
use App\Modules\Admissions\InfoMeetings\InfoMeetingEntry;
use Carbon\CarbonImmutable;

/**
 * Retention of the records of an information meeting (spec § 9): a record
 * never validated (« à vérifier » or discarded) is deleted three months
 * after its meeting, in the trash or not. A validated record keeps no typed
 * data (only the person and the candidatures it made).
 */
final class PurgeInfoMeetingEntries
{
    public const MONTHS = 3;

    /** @return int the records deleted in the current organisme */
    public function run(): int
    {
        $threshold = CarbonImmutable::now('Europe/Paris')->subMonths(self::MONTHS);

        return InfoMeetingEntry::query()
            ->whereIn('status', [InfoMeetingEntry::PENDING, InfoMeetingEntry::DISCARDED])
            ->whereIn('info_meeting_id', InfoMeeting::withTrashed()->where('starts_at', '<', $threshold)->select('id'))
            ->delete();
    }
}
