<?php

namespace App\Modules\Sessions\Trainers;

use App\Modules\Catalogue\Trainings;
use App\Modules\Core\Users\User;
use App\Modules\Crm\Public\Fiches;
use App\Modules\Sessions\Booklets\BookletAccess;
use App\Modules\Sessions\Enrolments\Enrolment;
use App\Modules\Sessions\Enrolments\EnrolmentStatus;
use App\Modules\Sessions\Permissions;
use App\Modules\Sessions\Planning\Seance;
use App\Modules\Sessions\Public\RealisedHours;
use App\Modules\Sessions\Sessions\TrainingSession;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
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
            ->whereIn('training_session_id', self::sessionIds($trainer)->select('id'))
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
        $sessions = self::sessionIds($trainer)->tap(fn ($q) => match ($filter) {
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
            fn (Enrolment $a, Enrolment $b) => strcmp($labels[$a->person_id]['label'] ?? '', $labels[$b->person_id]['label'] ?? ''),
        ])->values();
        $slice = $sorted->slice(max(0, $page - 1) * self::PER_PAGE, self::PER_PAGE)->values();

        $hours = RealisedHours::forEnrolments($slice->pluck('id')->all());
        $titles = app(Trainings::class)->findMany($sessions->pluck('training_id')->filter()->unique()->values()->all());
        $parcours = BookletAccess::parcours($user)->whereIn('enrolments.dossier_id', $slice->pluck('dossier_id')->all())->get()
            ->mapWithKeys(fn (Enrolment $e) => [$e->dossier_id.'|'.$e->person_id => true]);

        return [
            'rows' => $slice->map(function (Enrolment $e) use ($sessions, $next, $labels, $hours, $titles, $parcours): array {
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
    private static function sessionIds(Trainer $trainer)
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

    private static function startKey(?Seance $seance): string
    {
        return $seance === null ? '9' : '0'.$seance->date->toDateString().$seance->start();
    }
}
