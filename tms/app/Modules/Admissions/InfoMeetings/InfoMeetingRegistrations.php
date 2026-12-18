<?php

namespace App\Modules\Admissions\InfoMeetings;

use App\Exceptions\UserFacingHttpException;
use App\Modules\Admissions\AdmissionsVisibility;
use App\Modules\Admissions\Candidatures\Candidature;
use App\Modules\Admissions\Permissions;
use App\Modules\Catalogue\Trainings;
use App\Modules\Core\Users\User;
use App\Modules\Crm\Public\Fiches;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Candidatures registered to an information meeting: chosen on a new
 * candidature among the planned or running meetings (in the user's reading
 * scope, out of the trash) that present its training; listed on the meeting,
 * whose attendance is marked from its Paris day on.
 */
final class InfoMeetingRegistrations
{
    public const ATTENDANCES = ['present', 'absent'];

    public const INVALID = 'Choisissez une info collective à venir ou en cours qui présente la formation visée.';

    /**
     * The meetings a new candidature may join, soonest first.
     *
     * @return list<array{id: string, label: string, day: string, training_ids: list<string>}>
     */
    public static function offered(User $user): array
    {
        $meetings = AdmissionsVisibility::infoMeetings(InfoMeeting::query(), $user)
            ->where('ends_at', '>=', CarbonImmutable::now())->orderBy('starts_at')->limit(100)->get();
        $trainings = DB::table(InfoMeeting::TRAININGS_TABLE)->whereIn('info_meeting_id', $meetings->modelKeys())
            ->orderBy('position')->get(['info_meeting_id', 'training_id'])->groupBy('info_meeting_id');

        return $meetings->map(fn (InfoMeeting $m) => [
            'id' => $m->id,
            'label' => $m->title.' · '.$m->starts_at->setTimezone('Europe/Paris')->format('d/m/Y H:i').($m->location ? ' · '.$m->location : ''),
            'day' => $m->day(),
            'training_ids' => ($trainings[$m->id] ?? collect())->pluck('training_id')->map(fn ($id) => (string) $id)->values()->all(),
        ])->values()->all();
    }

    /** The meeting chosen on a new candidature, or a validation error. */
    public static function check(mixed $meetingId, ?string $trainingId, User $user): string
    {
        $meeting = is_string($meetingId) && Str::isUuid($meetingId) ? InfoMeeting::query()->find($meetingId) : null;
        $ok = $meeting !== null && $trainingId !== null
            && $meeting->ends_at->greaterThanOrEqualTo(CarbonImmutable::now())
            && AdmissionsVisibility::allowsInfoMeeting($user, Permissions::INFO_MEETINGS_VIEW, $meeting)
            && in_array($trainingId, $meeting->trainingIds(), true);
        if (! $ok) {
            throw ValidationException::withMessages(['info_meeting_id' => self::INVALID]);
        }

        return $meeting->id;
    }

    /**
     * The candidatures registered to the meeting, by name.
     *
     * @return list<array<string, mixed>>
     */
    public static function forMeeting(InfoMeeting $meeting): array
    {
        $registrations = InfoMeetingRegistration::query()->where('info_meeting_id', $meeting->id)->get()->keyBy('candidature_id');
        $rows = Candidature::query()->whereIn('id', $registrations->keys())
            ->get(['id', 'number', 'person_id', 'training_id', 'status', 'pathway', 'positioning_sent_on', 'positioning_received_on', 'interview_at']);
        $moved = InfoMeeting::withTrashed()->whereIn('id', $registrations->pluck('moved_to_meeting_id')->filter()->unique()->values())
            ->get(['id', 'title', 'starts_at'])->keyBy('id');
        $personIds = $rows->pluck('person_id')->unique()->values()->all();
        $names = app(Fiches::class)->personLabels($personIds);
        $emails = app(Fiches::class)->personEmails($personIds);
        $forms = InfoMeetingInvitations::states($meeting, $rows->modelKeys());
        $titles = [];
        foreach (app(Trainings::class)->findMany($rows->pluck('training_id')->filter()->unique()->values()->all()) as $training) {
            $titles[$training->id] = $training->title;
        }

        return $rows->map(fn (Candidature $c) => [
            'candidature_id' => $c->id,
            'number' => $c->number,
            'name' => $names[$c->person_id]['label'] ?? '—',
            'training' => $c->training_id !== null ? ($titles[$c->training_id] ?? null) : null,
            'attendance' => $registrations[$c->id]->attendance,
            'stage' => $c->status->value,
            'pathway' => $c->pathway?->value,
            'positioning_sent_on' => $c->positioning_sent_on?->format('Y-m-d'),
            'positioning_received_on' => $c->positioning_received_on?->format('Y-m-d'),
            'interview_at' => $c->interview_at?->setTimezone('Europe/Paris')->format('Y-m-d H:i'),
            // An absent candidate moved to another meeting: kept here, for the figures.
            'moved_to' => ($to = $moved[$registrations[$c->id]->moved_to_meeting_id ?? ''] ?? null) === null ? null : [
                'title' => $to->title,
                'day' => $to->starts_at->setTimezone('Europe/Paris')->format('Y-m-d'),
                'url' => route('admissions.info-meetings.show', $to->id),
            ],
            'reminded_at' => $registrations[$c->id]->reminded_at?->setTimezone('Europe/Paris')->format('Y-m-d'),
            'reminder_status' => $registrations[$c->id]->reminder_status,
            // The personal record: none, sent (by e-mail), submitted, validated.
            'form' => $forms[$c->id] ?? 'none',
            'has_email' => ($emails[$c->person_id] ?? null) !== null,
            'url' => route('admissions.candidatures.show', $c->id),
        ])->sortBy(fn (array $r) => Str::lower(Str::ascii($r['name'])))->values()->all();
    }

    /** Attendance is marked from the Paris day of the meeting on. */
    public static function canMark(InfoMeeting $meeting): bool
    {
        return $meeting->day() <= CarbonImmutable::now('Europe/Paris')->format('Y-m-d');
    }

    public static function mark(InfoMeeting $meeting, Candidature $candidature, mixed $attendance): void
    {
        if ($attendance !== null && ! in_array($attendance, self::ATTENDANCES, true)) {
            throw ValidationException::withMessages(['attendance' => 'Choisissez « Présent » ou « Absent ».']);
        }
        if (! self::canMark($meeting)) {
            throw new UserFacingHttpException(409, 'La présence se note à partir du jour de l\'info collective.');
        }
        // The current meeting: on the candidature (its history follows); a meeting it was moved from: there only.
        if ($candidature->info_meeting_id === $meeting->id) {
            $candidature->update(['info_meeting_attendance' => $attendance]);
        } else {
            InfoMeetingRegistration::query()->where('info_meeting_id', $meeting->id)->where('candidature_id', $candidature->id)
                ->firstOrFail()->update(['attendance' => $attendance]);
        }
    }

    /**
     * Keeps the history in step with the candidature after each save: the
     * current meeting has its row (attendance copied); a meeting left by a
     * correction loses its row, one left by « Réinscrire » keeps it.
     */
    public static function sync(Candidature $candidature): void
    {
        if (! $candidature->wasChanged(['info_meeting_id', 'info_meeting_attendance']) && ! $candidature->wasRecentlyCreated) {
            return;
        }
        // Original values are still the previous ones in « saved » (empty after an insert).
        $previous = $candidature->getOriginal('info_meeting_id');
        if ($previous !== null && $previous !== $candidature->info_meeting_id) {
            InfoMeetingRegistration::query()->where('info_meeting_id', $previous)->where('candidature_id', $candidature->id)
                ->whereNull('moved_to_meeting_id')->delete();
        }
        if ($candidature->info_meeting_id !== null) {
            $row = InfoMeetingRegistration::query()->firstOrNew(['info_meeting_id' => $candidature->info_meeting_id, 'candidature_id' => $candidature->id]);
            $row->fill(['attendance' => $candidature->info_meeting_attendance, 'moved_to_meeting_id' => null, 'moved_at' => null])->save();
        }
    }

    /**
     * « Réinscrire » an absent candidate to another meeting that presents
     * the training: the first meeting keeps its row (moved_to).
     */
    public static function move(InfoMeeting $from, Candidature $candidature, string $toMeetingId, User $by): void
    {
        $row = InfoMeetingRegistration::query()->where('info_meeting_id', $from->id)->where('candidature_id', $candidature->id)->first();
        if ($row === null || $candidature->info_meeting_id !== $from->id) {
            throw new UserFacingHttpException(409, 'Ce candidat n\'est plus inscrit à cette info collective.');
        }
        $to = self::check($toMeetingId, $candidature->training_id, $by);
        if ($to === $from->id) {
            throw ValidationException::withMessages(['info_meeting_id' => 'Choisissez une autre info collective.']);
        }
        DB::transaction(function () use ($row, $candidature, $to): void {
            $row->update(['moved_to_meeting_id' => $to, 'moved_at' => CarbonImmutable::now()]);
            $candidature->update(['info_meeting_id' => $to, 'info_meeting_attendance' => null]);
        });
    }

    /**
     * The meeting of a candidature, for its page.
     *
     * @return array{id: string, title: string, day: string, starts: string, ends: string, location: ?string, attendance: ?string, url: string, trashed: bool}|null
     */
    public static function forCandidature(Candidature $candidature): ?array
    {
        $meeting = $candidature->info_meeting_id === null ? null : InfoMeeting::withTrashed()->find($candidature->info_meeting_id);
        if ($meeting === null) {
            return null;
        }
        $start = $meeting->starts_at->setTimezone('Europe/Paris');

        return [
            'id' => $meeting->id,
            'title' => $meeting->title,
            'day' => $start->format('Y-m-d'),
            'starts' => $start->format('H:i'),
            'ends' => $meeting->ends_at->setTimezone('Europe/Paris')->format('H:i'),
            'location' => $meeting->location,
            'attendance' => $candidature->info_meeting_attendance,
            'url' => route('admissions.info-meetings.show', $meeting->id),
            'trashed' => $meeting->trashed(),
        ];
    }
}
