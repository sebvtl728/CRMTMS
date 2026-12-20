<?php

namespace App\Modules\Sessions\Booklets\Journal;

use App\Exceptions\UserFacingHttpException;
use App\Modules\Catalogue\Trainings;
use App\Modules\Core\Access\AccessScope;
use App\Modules\Core\Access\Scopes;
use App\Modules\Core\Users\User;
use App\Modules\Crm\Public\Fiches;
use App\Modules\Sessions\Attendance\Attendance;
use App\Modules\Sessions\Booklets\BookletAccess;
use App\Modules\Sessions\Booklets\BookletProfile;
use App\Modules\Sessions\Booklets\CentrePages;
use App\Modules\Sessions\Booklets\FollowUpGrid;
use App\Modules\Sessions\Booklets\FollowUpPage;
use App\Modules\Sessions\Enrolments\Enrolment;
use App\Modules\Sessions\Permissions;
use App\Modules\Sessions\Planning\IndividualPlanning;
use App\Modules\Sessions\Planning\Seance;
use App\Modules\Sessions\Sessions\TrainingSession;
use App\Modules\Sessions\Trainers\Trainers;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The booklet filled from the séance (spec 2026-12-20 « depuis la séance »
 * § 4 and 5): the work and the competences seen, once for the group; an
 * observation and marks per trainee. The attendance stays the one of
 * Attendances: read here, never written. Every write locks the séance, then
 * the centre page it depends on.
 */
final class SeanceJournals
{
    public const MAX_WORK = 2000;

    public const MAX_OBSERVATION = 500;

    public const FUTURE = 'Cette séance n\'a pas encore eu lieu : son livret se remplit le jour même ou après.';

    public const CANCELLED = 'Cette séance est annulée : son livret ne se remplit plus.';

    public const VISAED = 'Mois visé : retirez d\'abord le visa.';

    public const SIGNED = 'L\'apprenant a déjà signé cette séance dans son livret.';

    public const UNKNOWN = 'Cette personne n\'est pas attendue à cette séance avec un livret.';

    public function __construct(private readonly FollowUpGrid $grid, private readonly Fiches $fiches, private readonly Trainings $trainings) {}

    /**
     * The trainees expected at the séance whose booklet has a centre part,
     * by name, with their attendance (an absence without its kind: never a
     * reason) and whether $user may write on them: the trainer of the séance
     * for all of them, catch-ups included; another scope for the booklets it reaches.
     *
     * @return list<array{enrolment_id: string, dossier_id: string, person_id: string, name: string, status: 'present'|'partial'|'absent'|null, can: bool, guest: bool}>
     */
    public function trainees(Seance $seance, User $user): array
    {
        $expected = IndividualPlanning::expectedAt($seance)->get();
        $pairs = $expected->map(fn ($e) => ['dossier_id' => $e->dossier_id, 'person_id' => $e->person_id])->values()->all();
        $centre = collect(array_merge(...array_values(BookletProfile::centreEnrolmentsMany($pairs)) ?: [[]]))->keyBy('id');
        $expected = $expected->filter(fn ($e) => $centre->has($e->id));
        if ($expected->isEmpty()) {
            return [];
        }
        $statuses = Attendance::query()->where('seance_id', $seance->id)->pluck('status', 'enrolment_id');
        $names = $this->fiches->personLabels($expected->pluck('person_id')->all());
        $reached = $this->reached($seance, $user, $expected);

        return $expected->map(fn ($e): array => [
            'enrolment_id' => $e->id, 'dossier_id' => $e->dossier_id, 'person_id' => $e->person_id,
            'name' => $names[$e->person_id]['label'] ?? 'Stagiaire',
            'status' => self::status($statuses[$e->id] ?? null),
            'can' => $reached === true || isset($reached[BookletProfile::key($e->dossier_id, $e->person_id)]),
            'guest' => $e->training_session_id !== $seance->training_session_id,
        ])->sortBy(fn (array $t) => mb_strtolower($t['name']).$t['enrolment_id'])->values()->all();
    }

    /** « absent » whatever its kind (excused or not). */
    public static function status(?string $status): ?string
    {
        return in_array($status, [null, Attendance::PRESENT, Attendance::PARTIAL], true) ? $status : 'absent';
    }

    /**
     * @param  Collection<int, Enrolment>  $expected
     * @return true|array<string, true>
     */
    private function reached(Seance $seance, User $user, Collection $expected): true|array
    {
        $scope = Scopes::of($user, Permissions::BOOKLETS_MANAGE);
        if ($scope === AccessScope::All) {
            return true;
        }
        if ($scope === AccessScope::Trainer) {
            $trainer = Trainers::forUser($user);

            return $trainer !== null && $seance->trainer_id === $trainer->id ? true : [];
        }
        if ($scope === null) {
            return [];
        }

        $rows = BookletAccess::parcours($user)->whereIn('enrolments.dossier_id', $expected->pluck('dossier_id')->all())
            ->whereIn('enrolments.person_id', $expected->pluck('person_id')->all())->get();

        return array_fill_keys($rows->map(fn (Enrolment $r) => BookletProfile::key($r->dossier_id, $r->person_id))->all(), true);
    }

    /**
     * Saves the work and the competences seen; null when nothing was typed
     * yet. 409 when someone saved since ($revision is the one read).
     *
     * @param  list<string>  $competences  keys; the ones the grid of the session never had are left out
     *
     * @throws ValidationException
     */
    public function saveWork(Seance $seance, ?string $work, array $competences, int $revision, User $by): ?SeanceJournal
    {
        $work = self::text($work, self::MAX_WORK, 'work');

        return DB::transaction(function () use ($seance, $work, $competences, $revision, $by): ?SeanceJournal {
            $locked = self::lock($seance);
            $journal = SeanceJournal::query()->where('seance_id', $locked->id)->first();
            if (($journal->revision ?? 0) !== $revision) {
                $name = $journal?->updated_by === null ? null : User::query()->whereKey($journal->updated_by)->value('name');
                throw new UserFacingHttpException(409, ($name ?? 'Une autre personne').' vient d\'enregistrer cette séance. Copiez votre texte, puis rechargez la page.');
            }
            $known = [...$this->competencesOf($locked), ...($journal->competences ?? [])];
            $competences = array_values(array_unique(array_intersect($competences, $known)));
            if ($journal === null && $work === null && $competences === []) {
                return null;
            }
            $journal ??= new SeanceJournal(['seance_id' => $locked->id]);
            $journal->fill(['work' => $work, 'competences' => $competences]);
            if ($journal->isDirty() || ! $journal->exists) {
                $journal->fill(['revision' => $revision + 1, 'updated_by' => $by->id])->save();
            }

            return $journal;
        });
    }

    /**
     * The grid of the training of the session (what can be seen at the séance).
     *
     * @return list<array{title: string, competences: list<array{key: string, title: string, skills: list<array{key: string, title: string}>}>}>
     */
    public function gridOf(Seance $seance): array
    {
        $trainingId = TrainingSession::withTrashed()->whereKey($seance->training_session_id)->value('training_id');

        return is_string($trainingId) ? $this->grid->ofTraining($trainingId) : [];
    }

    /**
     * @return list<string>
     */
    private function competencesOf(Seance $seance): array
    {
        return array_merge([], ...array_map(fn (array $type) => array_column($type['competences'], 'key'), $this->gridOf($seance)));
    }

    /**
     * The observation on one trainee (an empty one removes it); refused once
     * the month is visaed or this séance signed by the trainee. $read: the
     * text as it was displayed, 409 when it changed since (false: not checked).
     *
     * @throws ValidationException
     */
    public function saveObservation(Seance $seance, string $dossierId, string $personId, ?string $text, User $by, string|false|null $read = false): void
    {
        $text = self::text($text, self::MAX_OBSERVATION, 'text');
        DB::transaction(function () use ($seance, $dossierId, $personId, $text, $by, $read): void {
            $locked = self::lock($seance);
            $this->one($locked, ['dossier_id' => $dossierId, 'person_id' => $personId], $by);
            $page = FollowUpPage::query()->lockForUpdate()->where('dossier_id', $dossierId)->where('person_id', $personId)
                ->where('part', FollowUpPage::CENTRE)->where('month', $locked->date->startOfMonth()->toDateString())->first();
            if ($page?->visa_at !== null) {
                throw new UserFacingHttpException(409, self::VISAED);
            }
            if ($page !== null && MonthJournal::covers($page, $locked->id)) {
                throw new UserFacingHttpException(409, self::SIGNED);
            }
            $row = SeanceObservation::query()->where('seance_id', $locked->id)->where('dossier_id', $dossierId)->where('person_id', $personId)->first();
            $written = $row?->text;
            if ($read !== false && $written !== $text && $written !== self::text($read, PHP_INT_MAX, 'read')) {
                throw new UserFacingHttpException(409, 'Une autre personne vient de modifier cette observation. Copiez votre texte, puis rechargez la page.');
            }
            if ($text === null) {
                $row?->delete();
            } elseif ($row === null) {
                SeanceObservation::query()->create(['seance_id' => $locked->id, 'dossier_id' => $dossierId, 'person_id' => $personId, 'text' => $text, 'updated_by' => $by->id]);
            } elseif ($row->text !== $text) {
                $row->update(['text' => $text, 'updated_by' => $by->id]);
            }
        });
    }

    /**
     * Marks (A, ECA, NA) a competence or a skill of the centre grid: one
     * trainee ($pair; a null level clears it), or the whole group (null): the
     * present ones who have this key. Those marked otherwise are kept and
     * named, unless $replace.
     *
     * @param  array{dossier_id: string, person_id: string}|null  $pair
     * @return list<string> names of the trainees who keep another mark
     *
     * @throws ValidationException
     */
    public function mark(Seance $seance, string $key, ?string $level, ?array $pair, bool $replace, User $by): array
    {
        return DB::transaction(function () use ($seance, $key, $level, $pair, $replace, $by): array {
            $locked = self::lock($seance);
            if ($pair !== null) {
                $trainee = $this->one($locked, $pair, $by);
                if (! self::present($trainee)) {
                    throw ValidationException::withMessages(['key' => $trainee['status'] === null ? 'Saisissez d\'abord les présences.' : 'Un absent ne se cote pas depuis la séance.']);
                }
                $this->grid->set($pair['dossier_id'], $pair['person_id'], $key, FollowUpPage::CENTRE, $level, $by);

                return [];
            }
            if ($level === null) {
                throw ValidationException::withMessages(['level' => 'Choisissez A, ECA ou NA.']);
            }
            $present = array_values(array_filter($this->trainees($locked, $by), fn (array $t) => $t['can'] && self::present($t)));
            if ($present === []) {
                throw ValidationException::withMessages(['key' => 'Aucun présent à coter : saisissez d\'abord les présences.']);
            }
            $keys = $this->grid->keysMany($present);
            $marks = $this->grid->marksMany($present);
            $kept = [];
            foreach ($present as $t) {
                $id = BookletProfile::key($t['dossier_id'], $t['person_id']);
                $current = $marks[$id][$key] ?? null;
                if (! isset($keys[$id][$key]) || $current === $level) {
                    continue;
                }
                if ($current !== null && ! $replace) {
                    $kept[] = $t['name'];

                    continue;
                }
                $this->grid->set($t['dossier_id'], $t['person_id'], $key, FollowUpPage::CENTRE, $level, $by);
            }

            return $kept;
        });
    }

    /** The last séance of the same module before this one whose work was written. */
    public function previous(Seance $seance): ?SeanceJournal
    {
        $id = Seance::query()->where('session_module_id', $seance->session_module_id)->where('status', '<>', Seance::CANCELLED)
            ->where(fn ($q) => $q->where('date', '<', $seance->date->toDateString())
                ->orWhere(fn ($same) => $same->where('date', $seance->date->toDateString())->where('starts_at', '<', $seance->starts_at)))
            ->whereIn('id', SeanceJournal::query()->whereNotNull('work')->select('seance_id'))
            ->orderByDesc('date')->orderByDesc('starts_at')->value('id');

        return $id === null ? null : SeanceJournal::query()->where('seance_id', $id)->first();
    }

    /**
     * Among these séances, the past ones of a training with a booklet whose
     * work is not written (unless everyone was absent); three queries.
     *
     * @param  Collection<int, Seance>  $seances
     * @return array<string, true> by séance id
     */
    public function toFill(Collection $seances): array
    {
        $past = $seances->filter(fn (Seance $s) => ! $s->isCancelled() && $s->endsAtInstant()->isPast());
        if ($past->isEmpty()) {
            return [];
        }
        $ids = $past->pluck('id')->all();
        $sessions = TrainingSession::query()->whereIn('id', $past->pluck('training_session_id')->unique()->all())
            ->whereIn('training_id', $this->trainings->withFollowUpBooklet())->pluck('id')->flip();
        $written = SeanceJournal::query()->whereIn('seance_id', $ids)->whereNotNull('work')->pluck('seance_id')->flip();
        $empty = Attendance::query()->whereIn('seance_id', $ids)->groupBy('seance_id')
            ->havingRaw('count(*) filter (where status in (?, ?)) = 0', [Attendance::PRESENT, Attendance::PARTIAL])->pluck('seance_id')->flip();

        return array_fill_keys($past->filter(fn (Seance $s) => $sessions->has($s->training_session_id) && ! $written->has($s->id) && ! $empty->has($s->id))
            ->pluck('id')->all(), true);
    }

    /** Something of the booklet is written on the séance: it is never deleted. */
    public static function filled(string $seanceId): bool
    {
        return SeanceJournal::query()->where('seance_id', $seanceId)->where(fn ($q) => $q->whereNotNull('work')->orWhereRaw("competences <> '[]'::jsonb"))->exists()
            || SeanceObservation::query()->where('seance_id', $seanceId)->exists();
    }

    /**
     * @param  array{status: ?string}  $trainee
     */
    private static function present(array $trainee): bool
    {
        return in_array($trainee['status'], [Attendance::PRESENT, Attendance::PARTIAL], true);
    }

    /**
     * @param  array{dossier_id: string, person_id: string}  $pair
     * @return array{enrolment_id: string, dossier_id: string, person_id: string, name: string, status: 'present'|'partial'|'absent'|null, can: bool, guest: bool}
     *
     * @throws ValidationException
     */
    private function one(Seance $seance, array $pair, User $by): array
    {
        foreach ($this->trainees($seance, $by) as $trainee) {
            if ($trainee['can'] && $trainee['dossier_id'] === $pair['dossier_id'] && $trainee['person_id'] === $pair['person_id']) {
                return $trainee;
            }
        }

        throw ValidationException::withMessages(['person_id' => self::UNKNOWN]);
    }

    private static function lock(Seance $seance): Seance
    {
        $locked = Seance::query()->lockForUpdate()->findOrFail($seance->id);
        if ($locked->isCancelled()) {
            throw new UserFacingHttpException(409, self::CANCELLED);
        }
        if ($locked->date->toDateString() > CentrePages::today()->toDateString()) {
            throw new UserFacingHttpException(409, self::FUTURE);
        }

        return $locked;
    }

    /**
     * @throws ValidationException
     */
    private static function text(?string $text, int $max, string $field): ?string
    {
        $text = trim((string) $text);
        if (mb_strlen($text) > $max) {
            throw ValidationException::withMessages([$field => number_format($max, 0, ',', ' ').' caractères au plus.']);
        }

        return $text === '' ? null : $text;
    }
}
