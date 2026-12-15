<?php

namespace App\Modules\Sessions\Public;

use App\Modules\Catalogue\Trainings;
use App\Modules\Core\Users\User;
use App\Modules\Sessions\Enrolments\Enrolment;
use App\Modules\Sessions\Enrolments\EnrolmentStatus;
use App\Modules\Sessions\Permissions;
use App\Modules\Sessions\Sessions\TrainingSession;
use App\Modules\Sessions\SessionsVisibility;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Public service of what another module (Marches) reads of sessions:
 * plain arrays, Paris days; sessions in the trash are never given. The
 * caller never names a table of Sessions.
 *
 * @phpstan-type SessionRow array{id: string, label: string, number: string, training_id: string, das_id: string, starts_on: string, ends_on: string, status: string, capacity: ?int, planned_hours: ?string, cancel_reason_id: ?string, cancelled_on: ?string}
 */
final class SessionLookup
{
    /**
     * These sessions keyed by id (unknown or trashed ones left out), in a
     * fixed number of queries whatever their number.
     *
     * @param  list<string>  $ids
     * @return array<string, SessionRow>
     */
    public static function many(array $ids): array
    {
        $ids = array_values(array_unique(array_filter($ids, fn (string $id) => Str::isUuid($id))));
        if ($ids === []) {
            return [];
        }

        return self::rows(TrainingSession::query()->whereKey($ids)->orderBy('starts_on')->orderBy('number')->get());
    }

    /**
     * Every enrolment of these sessions, whatever its state, keyed by session
     * (sessions in the trash left out): what a « session » lot of Marches
     * reads to know whether a session started. One query.
     *
     * @param  list<string>  $sessionIds
     * @return array<string, list<array{id: string, status: string}>>
     */
    public static function enrolmentsOfSessions(array $sessionIds): array
    {
        $ids = array_values(array_unique(array_filter($sessionIds, fn (string $id) => Str::isUuid($id))));
        if ($ids === []) {
            return [];
        }
        $out = [];
        $rows = Enrolment::query()->whereIn('training_session_id', $ids)
            ->whereHas('session', fn ($q) => $q->whereNull('deleted_at'))->orderBy('id')->get(['id', 'training_session_id', 'status']);
        foreach ($rows as $e) {
            $out[(string) $e->training_session_id][] = ['id' => (string) $e->id, 'status' => $e->status->value];
        }

        return $out;
    }

    /**
     * The dossiers enrolled in each of these sessions (any enrolment state),
     * keyed by session. One query.
     *
     * @param  list<string>  $sessionIds
     * @return array<string, list<string>>
     */
    public static function dossiersOfSessions(array $sessionIds): array
    {
        $out = [];
        foreach (self::enrolmentDossiers($sessionIds) as $row) {
            $out[(string) $row->training_session_id][] = (string) $row->dossier_id;
        }

        return $out;
    }

    /**
     * @param  list<string>  $sessionIds
     * @return Collection<int, Enrolment>
     */
    private static function enrolmentDossiers(array $sessionIds): Collection
    {
        $ids = array_values(array_unique(array_filter($sessionIds, fn (string $id) => Str::isUuid($id))));

        return $ids === [] ? collect() : Enrolment::query()->whereIn('training_session_id', $ids)
            ->select(['training_session_id', 'dossier_id'])->distinct()->get();
    }

    /**
     * The person of each of these enrolments (any state, trashed sessions
     * included): for a list of trainees printed by another module. One query.
     *
     * @param  list<string>  $enrolmentIds
     * @return array<string, string> enrolment id => person id
     */
    public static function enrolmentPersons(array $enrolmentIds): array
    {
        $ids = array_values(array_unique(array_filter($enrolmentIds, fn (string $id) => Str::isUuid($id))));
        if ($ids === []) {
            return [];
        }

        return Enrolment::query()->whereKey($ids)->pluck('person_id', 'id')->map(fn ($id) => (string) $id)->all();
    }

    /**
     * Sessions $viewer may see (sessions.sessions.view and its scope) whose
     * title, number or training matches $q (empty: all), of these trainings
     * only when given, soonest first, at most $limit.
     *
     * @param  list<string>|null  $trainingIds
     * @return list<SessionRow>
     */
    public static function search(User $viewer, string $q, ?array $trainingIds = null, int $limit = 20): array
    {
        $q = trim($q);
        $query = SessionsVisibility::sessions(TrainingSession::query(), $viewer, Permissions::SESSIONS_VIEW)
            ->when($trainingIds !== null, fn (Builder $b) => $b->whereIn('training_id', array_values(array_filter($trainingIds ?? [], fn (string $id) => Str::isUuid($id)))));
        if ($q !== '') {
            $matching = array_map(fn ($t) => $t->id, app(Trainings::class)->search($q, null, 50));
            $like = '%'.addcslashes($q, '%_\\').'%';
            $query->where(fn (Builder $b) => $b->where('title', 'ilike', $like)->orWhere('number', 'ilike', $like)->orWhereIn('training_id', $matching));
        }

        return array_values(self::rows($query->orderByDesc('starts_on')->orderBy('number')->limit($limit)->get()));
    }

    /** $viewer may see the session $sessionId (not in the trash). */
    public static function canView(User $viewer, string $sessionId): bool
    {
        if (! Str::isUuid($sessionId)) {
            return false;
        }
        $session = TrainingSession::query()->find($sessionId);

        return $session !== null && SessionsVisibility::allows($viewer, Permissions::SESSIONS_VIEW, $session);
    }

    /**
     * The enrolments holding a place (enrolled, confirmed) of these
     * sessions, keyed by session (sessions in the trash left out). One query.
     *
     * @param  list<string>  $sessionIds
     * @return array<string, list<string>> enrolment ids
     */
    public static function heldEnrolments(array $sessionIds): array
    {
        $ids = array_values(array_unique(array_filter($sessionIds, fn (string $id) => Str::isUuid($id))));
        if ($ids === []) {
            return [];
        }

        return Enrolment::query()->join('training_sessions', 'training_sessions.id', '=', 'enrolments.training_session_id')
            ->whereNull('training_sessions.deleted_at')
            ->whereIn('enrolments.training_session_id', $ids)
            ->whereIn('enrolments.status', EnrolmentStatus::values(EnrolmentStatus::HOLDING_A_PLACE))
            ->orderBy('enrolments.id')
            ->get(['enrolments.id', 'enrolments.training_session_id'])
            ->groupBy('training_session_id')
            ->map(fn ($rows) => $rows->pluck('id')->map(fn ($id) => (string) $id)->values()->all())
            ->all();
    }

    /** $viewer may see the dossier $dossierId (sessions.dossiers.view and its scope; not in the trash). */
    public static function canViewDossier(User $viewer, string $dossierId): bool
    {
        return Billing::allows($viewer, Permissions::DOSSIERS_VIEW, $dossierId);
    }

    /** Whether $viewer may update this dossier (sessions.dossiers.update and its scope). */
    public static function canUpdateDossier(User $viewer, string $dossierId): bool
    {
        return Billing::allows($viewer, Permissions::DOSSIERS_UPDATE, $dossierId);
    }

    /**
     * @param  iterable<TrainingSession>  $sessions
     * @return array<string, SessionRow>
     */
    private static function rows(iterable $sessions): array
    {
        $sessions = collect($sessions);
        $trainings = app(Trainings::class)->findMany($sessions->pluck('training_id')->unique()->values()->all());

        return $sessions->mapWithKeys(fn (TrainingSession $s) => [$s->id => [
            'id' => $s->id,
            'label' => $s->label(($trainings[$s->training_id] ?? null)?->title),
            'number' => (string) $s->number,
            'training_id' => $s->training_id,
            'das_id' => $s->das_id,
            'starts_on' => $s->starts_on->toDateString(),
            'ends_on' => $s->ends_on->toDateString(),
            'status' => $s->status->value,
            'capacity' => $s->capacity,
            'planned_hours' => $s->planned_hours === null ? null : (string) $s->planned_hours,
            'cancel_reason_id' => $s->cancel_reason_id,
            'cancelled_on' => $s->cancelled_on?->toDateString(),
        ]])->all();
    }
}
