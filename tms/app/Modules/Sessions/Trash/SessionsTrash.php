<?php

namespace App\Modules\Sessions\Trash;

use App\Modules\Catalogue\Trainings;
use App\Modules\Core\Trash\TrashQuery;
use App\Modules\Core\Trash\TrashRow;
use App\Modules\Core\Trash\TrashSource;
use App\Modules\Core\Trash\TrashSources;
use App\Modules\Crm\Public\Fiches;
use App\Modules\Sessions\Booklets\FollowUpVisit;
use App\Modules\Sessions\Dossiers\Dossier;
use App\Modules\Sessions\Modules\SessionModule;
use App\Modules\Sessions\Notes\SessionNote;
use App\Modules\Sessions\Notes\SessionTask;
use App\Modules\Sessions\Planning\Seance;
use App\Modules\Sessions\Resources\Room;
use App\Modules\Sessions\Sessions\TrainingSession;
use App\Modules\Sessions\Trainers\Trainer;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * The Sessions types in the administrator's trash (spec 2026-12-06 § 6.3).
 * Only notes, tasks, unused rooms and séances without attendance (leaves)
 * are deleted for good after 12 months; sessions, dossiers, modules,
 * visits and trainers stay, out of the list.
 */
final class SessionsTrash
{
    public static function register(): void
    {
        $restorer = fn () => app(SessionsRestorer::class);

        TrashSources::register(new TrashSource('sessions.session', 'Session', (new TrainingSession)->getMorphClass(),
            self::sessions(...), fn (string $id) => $restorer()->session($id)));
        TrashSources::register(new TrashSource('sessions.dossier', 'Dossier', (new Dossier)->getMorphClass(),
            self::dossiers(...), fn (string $id) => $restorer()->dossier($id)));
        TrashSources::register(new TrashSource('sessions.module', 'Module de session', (new SessionModule)->getMorphClass(),
            self::modules(...), fn (string $id) => $restorer()->module($id)));
        TrashSources::register(new TrashSource('sessions.seance', 'Séance', (new Seance)->getMorphClass(),
            self::seances(...), fn (string $id) => $restorer()->seance($id), SessionsRestorer::purgeSeances(...)));
        TrashSources::register(new TrashSource('sessions.note', 'Note de session', (new SessionNote)->getMorphClass(),
            self::notes(...), fn (string $id) => $restorer()->note($id), SessionsRestorer::purgeNotes(...)));
        TrashSources::register(new TrashSource('sessions.task', 'Tâche de session', (new SessionTask)->getMorphClass(),
            self::tasks(...), fn (string $id) => $restorer()->task($id), SessionsRestorer::purgeTasks(...)));
        TrashSources::register(new TrashSource('sessions.visit', 'Visite en entreprise', (new FollowUpVisit)->getMorphClass(),
            self::visits(...), fn (string $id) => $restorer()->visit($id)));
        TrashSources::register(new TrashSource('sessions.room', 'Salle', (new Room)->getMorphClass(),
            self::rooms(...), fn (string $id) => $restorer()->room($id), SessionsRestorer::purgeRooms(...)));
        TrashSources::register(new TrashSource('sessions.trainer', 'Formateur', (new Trainer)->getMorphClass(),
            self::trainers(...), fn (string $id) => $restorer()->trainer($id)));
    }

    /** @return list<TrashRow> */
    private static function sessions(TrashQuery $q): array
    {
        $rows = $q->apply(TrainingSession::query()->when($q->search, fn (Builder $b, string $s) => $b->where(
            fn (Builder $w) => $w->where('number', 'ilike', self::like($s))->orWhere('title', 'ilike', self::like($s)))))->get();
        $titles = self::trainingTitles($rows->pluck('training_id')->all());

        return $rows->map(fn (TrainingSession $s) => new TrashRow($s->id, $s->label($titles[$s->training_id] ?? null),
            self::at($s->deleted_at), null, route('sessions.show', $s->id)))->all();
    }

    /** @return list<TrashRow> */
    private static function dossiers(TrashQuery $q): array
    {
        $rows = $q->apply(Dossier::query()->when($q->search, fn (Builder $b, string $s) => $b->where('number', 'ilike', self::like($s))))->get();
        $fiches = app(Fiches::class);
        $organisations = $fiches->organisationLabels(array_values(array_filter($rows->pluck('account_organisation_id')->all())));
        $people = $fiches->personLabels(array_values(array_filter($rows->pluck('account_person_id')->all())));

        return $rows->map(fn (Dossier $d) => new TrashRow($d->id, 'Dossier '.$d->number, self::at($d->deleted_at),
            ($organisations[$d->account_organisation_id ?? ''] ?? $people[$d->account_person_id ?? ''] ?? null)['label'] ?? null,
            route('dossiers.show', $d->id)))->all();
    }

    /** @return list<TrashRow> */
    private static function modules(TrashQuery $q): array
    {
        $rows = $q->apply(SessionModule::query()->when($q->search, fn (Builder $b, string $s) => $b->where('title', 'ilike', self::like($s))))->get();
        $sessions = self::sessionLabels($rows->pluck('training_session_id')->all());

        return $rows->map(fn (SessionModule $m) => new TrashRow($m->id, $m->title, self::at($m->deleted_at),
            $sessions[$m->training_session_id] ?? null))->all();
    }

    /** @return list<TrashRow> */
    private static function seances(TrashQuery $q): array
    {
        $rows = $q->apply(Seance::query()->when($q->search, fn (Builder $b, string $s) => $b->where(fn (Builder $w) => $w
            ->whereRaw("to_char(date, 'DD/MM/YYYY') ilike ?", [self::like($s)])
            ->orWhereIn('training_session_id', self::sessionsNamed($s)))))->get();
        $sessions = self::sessionLabels($rows->pluck('training_session_id')->all());

        return $rows->map(fn (Seance $s) => new TrashRow($s->id,
            'Séance du '.$s->date->format('d/m/Y').' '.$s->start().'–'.$s->end(), self::at($s->deleted_at),
            $sessions[$s->training_session_id] ?? null))->all();
    }

    /** @return list<TrashRow> */
    private static function notes(TrashQuery $q): array
    {
        $rows = $q->apply(SessionNote::query()->when($q->search, fn (Builder $b, string $s) => $b->where(fn (Builder $w) => $w
            ->where('body', 'ilike', self::like($s))->orWhereIn('training_session_id', self::sessionsNamed($s)))))->get();
        $sessions = self::sessionLabels($rows->pluck('training_session_id')->all());

        return $rows->map(fn (SessionNote $n) => new TrashRow($n->id, Str::limit($n->body, 60), self::at($n->deleted_at),
            $sessions[$n->training_session_id] ?? null))->all();
    }

    /** @return list<TrashRow> */
    private static function tasks(TrashQuery $q): array
    {
        $rows = $q->apply(SessionTask::query()->when($q->search, fn (Builder $b, string $s) => $b->where('title', 'ilike', self::like($s))))->get();
        $sessions = self::sessionLabels($rows->pluck('training_session_id')->all());

        return $rows->map(fn (SessionTask $t) => new TrashRow($t->id, $t->title, self::at($t->deleted_at),
            $sessions[$t->training_session_id] ?? null))->all();
    }

    /** @return list<TrashRow> */
    private static function visits(TrashQuery $q): array
    {
        $rows = $q->apply(FollowUpVisit::query()->when($q->search, fn (Builder $b, string $s) => $b->where(fn (Builder $w) => $w
            ->whereIn('person_id', app(Fiches::class)->personIdsNamed($s))
            ->orWhereIn('dossier_id', Dossier::withTrashed()->where('number', 'ilike', self::like($s))->select('id')))))->get();
        $people = app(Fiches::class)->personLabels(array_values(array_unique($rows->pluck('person_id')->all())));
        $numbers = Dossier::withTrashed()->whereKey($rows->pluck('dossier_id')->unique()->all())->pluck('number', 'id')->all();

        return $rows->map(fn (FollowUpVisit $v) => new TrashRow($v->id, 'Visite du '.$v->visited_on->format('d/m/Y'), self::at($v->deleted_at),
            trim(($people[$v->person_id]['label'] ?? '').' – Dossier '.($numbers[$v->dossier_id] ?? ''), ' –')))->all();
    }

    /** @return list<TrashRow> */
    private static function rooms(TrashQuery $q): array
    {
        return $q->apply(Room::query()->when($q->search, fn (Builder $b, string $s) => $b->where('name', 'ilike', self::like($s))))->get()
            ->map(fn (Room $r) => new TrashRow($r->id, $r->name, self::at($r->deleted_at)))->all();
    }

    /** @return list<TrashRow> */
    private static function trainers(TrashQuery $q): array
    {
        $fiches = app(Fiches::class);
        $rows = $q->apply(Trainer::query()->when($q->search, fn (Builder $b, string $s) => $b->whereIn('person_id', $fiches->personIdsNamed($s))))->get();
        $people = $fiches->personLabels(array_values(array_unique($rows->pluck('person_id')->all())));

        return $rows->map(fn (Trainer $t) => new TrashRow($t->id, $people[$t->person_id]['label'] ?? 'Formateur',
            self::at($t->deleted_at), SessionsRestorer::TRAINER_NOTE))->all();
    }

    /**
     * Labels « <intitulé ou formation> (S-…) » of these sessions, trashed ones included.
     *
     * @param  list<string>  $ids
     * @return array<string, string>
     */
    private static function sessionLabels(array $ids): array
    {
        $sessions = TrainingSession::withTrashed()->whereKey(array_values(array_unique($ids)))->get(['id', 'title', 'number', 'training_id']);
        $titles = self::trainingTitles($sessions->pluck('training_id')->all());

        return $sessions->mapWithKeys(fn (TrainingSession $s) => [$s->id => $s->label($titles[$s->training_id] ?? null)])->all();
    }

    /**
     * @param  list<string>  $ids
     * @return array<string, string>
     */
    private static function trainingTitles(array $ids): array
    {
        return array_map(fn ($t) => $t->title, app(Trainings::class)->findMany(array_values(array_unique($ids))));
    }

    /**
     * Sessions, trashed ones included, whose number or title contains $search.
     *
     * @return Builder<TrainingSession>
     */
    private static function sessionsNamed(string $search): Builder
    {
        return TrainingSession::withTrashed()->where(fn (Builder $w) => $w->where('number', 'ilike', self::like($search))
            ->orWhere('title', 'ilike', self::like($search)))->select('id');
    }

    private static function like(string $search): string
    {
        return '%'.addcslashes($search, '%_\\').'%';
    }

    private static function at(mixed $deletedAt): CarbonImmutable
    {
        return CarbonImmutable::parse($deletedAt);
    }
}
