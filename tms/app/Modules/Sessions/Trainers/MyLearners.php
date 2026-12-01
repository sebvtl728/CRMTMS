<?php

namespace App\Modules\Sessions\Trainers;

use App\Modules\Catalogue\Trainings;
use App\Modules\Core\Users\User;
use App\Modules\Crm\Public\Fiches;
use App\Modules\Sessions\Attendance\Signing\AttendanceSignature;
use App\Modules\Sessions\Attendance\Signing\Halves;
use App\Modules\Sessions\Attendance\Signing\SignSlot;
use App\Modules\Sessions\Booklets\BookletAccess;
use App\Modules\Sessions\Enrolments\Enrolment;
use App\Modules\Sessions\Enrolments\EnrolmentStatus;
use App\Modules\Sessions\Permissions;
use App\Modules\Sessions\Planning\IndividualPlanning;
use App\Modules\Sessions\Planning\Seance;
use App\Modules\Sessions\Public\RealisedHours;
use App\Modules\Sessions\Sessions\TrainingSession;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;

/**
 * « Mes apprenants » of a trainer: the trainees (live enrolments, neither
 * cancelled nor waitlisted) of the sessions (out of the trash) where he has
 * at least one séance not cancelled. No other right opens them: the page and
 * its follow-up read through enrolment(). A fixed number of queries per page.
 */
final class MyLearners
{
    public const PER_PAGE = 50;

    public const FILTERS = ['current', 'upcoming', 'ended'];

    /** Days a finished session stays listed. */
    public const ENDED_DAYS = 90;

    public static function trainerOf(User $user): ?Trainer
    {
        return $user->can(Permissions::SEANCES_VIEW) ? Trainers::forUser($user) : null;
    }

    public static function enrolment(User $user, string $enrolmentId): ?Enrolment
    {
        if (! Str::isUuid($enrolmentId) || ($trainer = self::trainerOf($user)) === null) {
            return null;
        }

        return Enrolment::query()->whereKey($enrolmentId)
            ->whereNotIn('status', [EnrolmentStatus::Cancelled->value, EnrolmentStatus::Waitlisted->value])
            ->whereIn('training_session_id', self::sessions($trainer)->select('id'))
            ->first();
    }

    /**
     * @return array{rows: list<array<string, mixed>>, total: int}
     */
    public static function rows(User $user, string $filter, ?string $search, int $page): array
    {
        if (($trainer = self::trainerOf($user)) === null) {
            return ['rows' => [], 'total' => 0];
        }
        $today = TrainingSession::today();
        $sessions = self::sessions($trainer)->tap(fn ($q) => match ($filter) {
            'upcoming' => $q->whereDate('starts_on', '>', $today->toDateString()),
            'ended' => $q->whereDate('ends_on', '<', $today->toDateString())
                ->whereDate('ends_on', '>=', $today->subDays(self::ENDED_DAYS)->toDateString()),
            default => $q->whereDate('starts_on', '<=', $today->toDateString())->whereDate('ends_on', '>=', $today->toDateString()),
        })->get()->keyBy('id');
        $enrolments = Enrolment::query()->whereIn('training_session_id', $sessions->keys()->all())
            ->whereNotIn('status', [EnrolmentStatus::Cancelled->value, EnrolmentStatus::Waitlisted->value])->get();
        $labels = app(Fiches::class)->personLabels($enrolments->pluck('person_id')->map(fn ($id) => (string) $id)->all());

        // Accent- and case-insensitive on the labels already loaded: a trainer's learners are few.
        $needle = $search === null ? '' : Str::lower(Str::ascii(trim($search)));
        if ($needle !== '') {
            $enrolments = $enrolments->filter(fn (Enrolment $e) => str_contains(Str::lower(Str::ascii($labels[$e->person_id]['label'] ?? '')), $needle));
        }

        $next = self::nextSeances($trainer, $sessions->keys()->all());
        $sorted = $enrolments->sortBy([
            fn (Enrolment $a, Enrolment $b) => self::startKey($next[$a->training_session_id] ?? null) <=> self::startKey($next[$b->training_session_id] ?? null),
            fn (Enrolment $a, Enrolment $b) => self::sortKey($labels[$a->person_id]['label'] ?? '') <=> self::sortKey($labels[$b->person_id]['label'] ?? ''),
        ])->values();
        $slice = $sorted->slice(max(0, $page - 1) * self::PER_PAGE, self::PER_PAGE)->values();

        $hours = RealisedHours::forEnrolments($slice->pluck('id')->all());
        $titles = app(Trainings::class)->findMany($sessions->pluck('training_id')->filter()->unique()->values()->all());
        $unsigned = self::unsigned($slice, $today);
        $parcours = BookletAccess::parcours($user)->whereIn('enrolments.dossier_id', $slice->pluck('dossier_id')->all())->get()
            ->mapWithKeys(fn (Enrolment $e) => [$e->dossier_id.'|'.$e->person_id => true]);

        return [
            'rows' => $slice->map(function (Enrolment $e) use ($sessions, $next, $labels, $hours, $titles, $parcours, $unsigned): array {
                $session = $sessions[$e->training_session_id];
                $seance = $next[$e->training_session_id] ?? null;

                return [
                    'enrolment_id' => $e->id,
                    'trainee' => $labels[$e->person_id]['label'] ?? '',
                    'session' => [
                        'label' => $session->label($titles[$session->training_id]->title ?? null),
                        'starts_on' => $session->starts_on->toDateString(),
                        'ends_on' => $session->ends_on->toDateString(),
                    ],
                    'next_seance' => $seance === null ? null : [
                        'date' => $seance->date->toDateString(),
                        'starts_at' => $seance->start(),
                        'ends_at' => $seance->end(),
                    ],
                    'hours' => [
                        'realised_minutes' => $hours[$e->id]['realised_minutes'],
                        'planned_minutes' => $hours[$e->id]['enrolment_planned_minutes'],
                    ],
                    'signature_missing' => isset($unsigned[$e->id]),
                    'booklet_href' => isset($parcours[$e->dossier_id.'|'.$e->person_id]) ? "/livrets/{$e->dossier_id}/{$e->person_id}" : null,
                    'suivi_href' => "/mes-apprenants/{$e->id}",
                ];
            })->all(),
            'total' => $sorted->count(),
        ];
    }

    /**
     * The sessions (out of the trash) where he has a séance not cancelled.
     *
     * @return Builder<TrainingSession>
     */
    private static function sessions(Trainer $trainer)
    {
        return TrainingSession::query()->whereIn('id', Seance::query()
            ->where('trainer_id', $trainer->id)->where('status', '<>', Seance::CANCELLED)->select('training_session_id'));
    }

    /**
     * His first séance not cancelled still to end, per session.
     *
     * @param  list<string>  $sessionIds
     * @return array<string, Seance>
     */
    private static function nextSeances(Trainer $trainer, array $sessionIds): array
    {
        $now = CarbonImmutable::now('Europe/Paris');
        $next = [];
        $seances = Seance::query()->where('trainer_id', $trainer->id)->where('status', '<>', Seance::CANCELLED)
            ->whereIn('training_session_id', $sessionIds)->whereDate('date', '>=', $now->toDateString())
            ->orderBy('date')->orderBy('starts_at')->get();
        foreach ($seances as $seance) {
            if (! isset($next[$seance->training_session_id]) && $seance->endsAtInstant()->greaterThan($now)) {
                $next[$seance->training_session_id] = $seance;
            }
        }

        return $next;
    }

    /**
     * The trainees expected today at a half-day open today of their session and who have not signed it.
     *
     * @param  Collection<int, Enrolment>  $enrolments
     * @return array<string, true> keyed by enrolment id
     */
    private static function unsigned(Collection $enrolments, CarbonImmutable $today): array
    {
        $day = $today->toDateString();
        $slots = SignSlot::query()->whereIn('training_session_id', $enrolments->pluck('training_session_id')->unique()->values()->all())
            ->whereDate('date', $day)->where('status', SignSlot::OPEN)->get();
        if ($slots->isEmpty()) {
            return [];
        }
        $signed = AttendanceSignature::query()->whereIn('slot_id', $slots->pluck('id')->all())
            ->whereIn('enrolment_id', $enrolments->pluck('id')->all())->get()->groupBy('enrolment_id')
            ->map(fn ($rows) => $rows->pluck('slot_id')->flip());
        $planned = IndividualPlanning::seancesOf($enrolments, $day, $day);
        $out = [];
        foreach ($enrolments as $e) {
            foreach ($planned[$e->id] ?? [] as $p) {
                $halves = Halves::of($p->start, $p->end);
                $missing = $slots->first(fn (SignSlot $slot) => $slot->training_session_id === $e->training_session_id
                    && $slot->training_session_id === $p->seance->training_session_id
                    && in_array($slot->half, $halves, true) && ! isset($signed[$e->id][$slot->id]));
                if ($missing !== null) {
                    $out[$e->id] = true;
                }
            }
        }

        return $out;
    }

    private static function sortKey(string $label): string
    {
        return Str::ascii(Str::lower($label));
    }

    private static function startKey(?Seance $seance): string
    {
        return $seance === null ? '9' : '0'.$seance->date->toDateString().$seance->start();
    }
}
