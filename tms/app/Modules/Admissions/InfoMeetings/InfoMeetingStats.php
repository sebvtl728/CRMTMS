<?php

namespace App\Modules\Admissions\InfoMeetings;

use App\Modules\Admissions\Candidatures\Candidature;

/**
 * Figures of information meetings: the candidatures registered to them and
 * their attendance, the personal records filled in, the candidatures opened
 * from the records received (shared QR code or typed by the team).
 */
final class InfoMeetingStats
{
    /**
     * @return array{registered: int, present: int, absent: int, unmarked: int, rate: int|null, forms_filled: int, qr_candidatures: int}
     */
    public static function forMeeting(InfoMeeting $meeting): array
    {
        $attendance = self::attendance([$meeting->id])[$meeting->id];
        $registered = Candidature::query()->where('info_meeting_id', $meeting->id)->select('id');
        $marked = $attendance['present'] + $attendance['absent'];
        $created = 0;
        foreach (InfoMeetingEntry::query()->where('info_meeting_id', $meeting->id)->where('status', InfoMeetingEntry::VALIDATED)
            ->whereNull('candidature_id')->pluck('candidature_ids') as $ids) {
            $created += count((array) $ids);
        }

        return [
            ...$attendance,
            'unmarked' => $attendance['registered'] - $marked,
            // Share of the present among the candidates whose attendance is marked.
            'rate' => $marked === 0 ? null : (int) round($attendance['present'] * 100 / $marked),
            'forms_filled' => InfoMeetingInvitation::query()->where('info_meeting_id', $meeting->id)
                ->whereNotNull('submitted_at')->whereIn('candidature_id', $registered)->count(),
            'qr_candidatures' => $created,
        ];
    }

    /**
     * Registered candidatures and their attendance, per meeting (one query).
     *
     * @param  list<string>  $meetingIds
     * @return array<string, array{registered: int, present: int, absent: int}>
     */
    public static function attendance(array $meetingIds): array
    {
        $out = array_fill_keys($meetingIds, ['registered' => 0, 'present' => 0, 'absent' => 0]);
        if ($meetingIds === []) {
            return $out;
        }
        $rows = Candidature::query()->whereIn('info_meeting_id', $meetingIds)->toBase()
            ->selectRaw('info_meeting_id, info_meeting_attendance, count(*) as n')
            ->groupBy('info_meeting_id', 'info_meeting_attendance')->get();
        foreach ($rows as $row) {
            $out[$row->info_meeting_id]['registered'] += (int) $row->n;
            if (in_array($row->info_meeting_attendance, InfoMeetingRegistrations::ATTENDANCES, true)) {
                $out[$row->info_meeting_id][$row->info_meeting_attendance] += (int) $row->n;
            }
        }

        return $out;
    }
}
