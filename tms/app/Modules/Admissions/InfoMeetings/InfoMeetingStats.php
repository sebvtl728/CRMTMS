<?php

namespace App\Modules\Admissions\InfoMeetings;

use App\Modules\Admissions\Candidatures\Candidature;
use App\Modules\Admissions\Candidatures\CandidatureStatus;

/**
 * Figures of information meetings: the candidatures registered to them and
 * their attendance, the personal records filled in, the candidatures opened
 * from the records received (shared QR code or typed by the team).
 */
final class InfoMeetingStats
{
    /**
     * @return array{registered: int, present: int, absent: int, unmarked: int, rate: int|null, forms_filled: int, qr_candidatures: int, tests_sent: int, interviews: int}
     */
    public static function forMeeting(InfoMeeting $meeting): array
    {
        $attendance = self::attendance([$meeting->id])[$meeting->id];
        $registered = InfoMeetingRegistration::query()->where('info_meeting_id', $meeting->id)->select('candidature_id');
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
            // Conversion of the present (moved away or not): test sent, then interview or admitted.
            'tests_sent' => Candidature::query()->whereIn('id', $present = InfoMeetingRegistration::query()->where('info_meeting_id', $meeting->id)
                ->where('attendance', 'present')->select('candidature_id'))->whereNotNull('positioning_sent_on')->count(),
            'interviews' => Candidature::query()->whereIn('id', $present)
                ->whereIn('status', [CandidatureStatus::Interview->value, CandidatureStatus::OnHold->value, CandidatureStatus::Admitted->value])->count(),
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
        $rows = InfoMeetingRegistration::query()->whereIn('info_meeting_id', $meetingIds)->toBase()
            ->selectRaw('info_meeting_id, attendance, count(*) as n')
            ->groupBy('info_meeting_id', 'attendance')->get();
        foreach ($rows as $row) {
            $out[$row->info_meeting_id]['registered'] += (int) $row->n;
            if (in_array($row->attendance, InfoMeetingRegistrations::ATTENDANCES, true)) {
                $out[$row->info_meeting_id][$row->attendance] += (int) $row->n;
            }
        }

        return $out;
    }
}
