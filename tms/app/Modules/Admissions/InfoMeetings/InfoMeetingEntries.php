<?php

namespace App\Modules\Admissions\InfoMeetings;

use App\Exceptions\UserFacingHttpException;
use App\Modules\Core\Users\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Stores a received record « à vérifier » (spec § 5.3): checked values,
 * consent time, nothing about the device. At most MAX per meeting.
 */
final class InfoMeetingEntries
{
    public const MAX = 200;

    public const FULL = 'Le nombre de fiches est atteint, adressez-vous à l\'animateur.';

    /**
     * @param  array<string, mixed>  $clean  EntryForm::validate()
     */
    public function submit(InfoMeeting $meeting, array $clean, string $source, ?User $by, ?string $candidatureId = null): InfoMeetingEntry
    {
        return DB::transaction(function () use ($meeting, $clean, $source, $by, $candidatureId): InfoMeetingEntry {
            $locked = InfoMeeting::query()->lockForUpdate()->findOrFail($meeting->id);
            if ($locked->entries()->count() >= self::MAX) {
                throw new UserFacingHttpException(409, self::FULL);
            }
            $now = CarbonImmutable::now();

            return $locked->entries()->create([
                'source' => $source,
                'data' => $clean,
                'consent_at' => $now,
                'submitted_at' => $now,
                'entered_by' => $by?->id,
                'candidature_id' => $candidatureId,
            ]);
        });
    }
}
