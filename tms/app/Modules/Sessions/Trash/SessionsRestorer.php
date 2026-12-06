<?php

namespace App\Modules\Sessions\Trash;

use App\Exceptions\UserFacingHttpException;
use App\Modules\Catalogue\Trainings;
use App\Modules\Core\Trash\TrashRetention;
use App\Modules\Crm\Public\Fiches;
use App\Modules\Sessions\Booklets\FollowUpVisit;
use App\Modules\Sessions\Dossiers\Dossier;
use App\Modules\Sessions\Modules\SessionModule;
use App\Modules\Sessions\Modules\SessionModules;
use App\Modules\Sessions\Notes\SessionNote;
use App\Modules\Sessions\Notes\SessionTask;
use App\Modules\Sessions\Planning\Seance;
use App\Modules\Sessions\Planning\Seances;
use App\Modules\Sessions\Public\DossierRestoreGuards;
use App\Modules\Sessions\Resources\Room;
use App\Modules\Sessions\Resources\Rooms;
use App\Modules\Sessions\Sessions\SessionWriter;
use App\Modules\Sessions\Sessions\TrainingSession;
use App\Modules\Sessions\Trainers\Trainer;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * The single restore door of each Sessions type (spec 2026-12-06 § 6.2):
 * the administrator's trash and the « Restaurer » buttons go through it.
 * A restore refuses, with a French message (409), what would leave the
 * data inconsistent: a parent still in the trash, a clash with a live row,
 * a closed month.
 */
final class SessionsRestorer
{
    public const ALREADY = 'Cet élément a déjà été restauré.';

    public const QUOTE_TAKEN = 'Un autre dossier a été créé depuis ce devis : il ne peut pas y en avoir deux.';

    public const TRAINER_TWICE = 'Cette personne est déjà formateur : la fiche ne peut pas être restaurée en double.';

    public const TRAINER_NOTE = 'Le lien au compte utilisateur est à refaire sur la fiche du formateur.';

    public function __construct(
        private readonly SessionWriter $sessions,
        private readonly SessionModules $modules,
        private readonly Seances $seances,
        private readonly Fiches $fiches,
        private readonly Trainings $trainings,
    ) {}

    public function session(string $id): string
    {
        $session = $this->trashed(TrainingSession::class, $id);
        $this->sessions->restore($session);

        return route('sessions.show', $session->id);
    }

    public function dossier(string $id): string
    {
        return DB::transaction(function () use ($id): string {
            $dossier = $this->trashed(Dossier::class, $id, lock: true);
            if ($dossier->quote_id !== null && Dossier::query()->where('quote_id', $dossier->quote_id)->exists()) {
                throw new UserFacingHttpException(409, self::QUOTE_TAKEN);
            }
            $this->requireAccount($dossier->account_organisation_id, $dossier->account_person_id);
            if (($refusal = DossierRestoreGuards::refusal($dossier->id)) !== null) {
                throw new UserFacingHttpException(409, $refusal);
            }
            try {
                $dossier->restore();
            } catch (UniqueConstraintViolationException) {
                throw new UserFacingHttpException(409, self::QUOTE_TAKEN);
            }

            return route('dossiers.show', $dossier->id);
        });
    }

    public function module(string $id): string
    {
        $module = $this->trashed(SessionModule::class, $id);
        $this->requireSession($module->training_session_id);
        $this->modules->restore($module);

        return route('sessions.show', $module->training_session_id);
    }

    public function seance(string $id): string
    {
        $seance = $this->trashed(Seance::class, $id);
        $this->requireSession($seance->training_session_id);
        $module = SessionModule::withTrashed()->find($seance->session_module_id);
        if ($module !== null && $module->trashed()) {
            throw self::parent('le module', $module->title);
        }
        $this->seances->restore($seance);

        return route('sessions.show', $seance->training_session_id);
    }

    public function note(string $id): string
    {
        return DB::transaction(function () use ($id): string {
            $note = $this->trashed(SessionNote::class, $id, lock: true);
            $this->requireSession($note->training_session_id);
            $note->restore();

            return route('sessions.show', $note->training_session_id);
        });
    }

    public function task(string $id): string
    {
        return DB::transaction(function () use ($id): string {
            $task = $this->trashed(SessionTask::class, $id, lock: true);
            $this->requireSession($task->training_session_id);
            $task->restore();

            return route('sessions.show', $task->training_session_id);
        });
    }

    public function visit(string $id): string
    {
        return DB::transaction(function () use ($id): string {
            $visit = $this->trashed(FollowUpVisit::class, $id, lock: true);
            $dossier = Dossier::withTrashed()->find($visit->dossier_id);
            if ($dossier !== null && $dossier->trashed()) {
                throw self::parent('le dossier', $dossier->number);
            }
            $visit->restore();

            return route('sessions.booklets.show', [$visit->dossier_id, $visit->person_id]);
        });
    }

    public function room(string $id): string
    {
        DB::transaction(fn () => $this->trashed(Room::class, $id, lock: true)->restore());

        return route('admin.sessions-settings.index');
    }

    public function trainer(string $id): string
    {
        return DB::transaction(function () use ($id): string {
            $trainer = $this->trashed(Trainer::class, $id, lock: true);
            $this->requireAccount(null, $trainer->person_id);
            if (Trainer::query()->where('person_id', $trainer->person_id)->exists()) {
                throw new UserFacingHttpException(409, self::TRAINER_TWICE);
            }
            try {
                $trainer->restore();
            } catch (UniqueConstraintViolationException) {
                throw new UserFacingHttpException(409, self::TRAINER_TWICE);
            }

            return route('trainers.show', $trainer->id);
        });
    }

    /** Session notes trashed before $cutoff, deleted for good (leaves). */
    public static function purgeNotes(CarbonImmutable $cutoff): int
    {
        return self::purge(SessionNote::onlyTrashed()->where('deleted_at', '<', $cutoff)->pluck('id')->all(), SessionNote::class);
    }

    /** Session tasks trashed before $cutoff, deleted for good (leaves). */
    public static function purgeTasks(CarbonImmutable $cutoff): int
    {
        return self::purge(SessionTask::onlyTrashed()->where('deleted_at', '<', $cutoff)->pluck('id')->all(), SessionTask::class);
    }

    /** Rooms trashed before $cutoff and used by no séance, deleted for good. */
    public static function purgeRooms(CarbonImmutable $cutoff): int
    {
        $ids = Room::onlyTrashed()->where('deleted_at', '<', $cutoff)->pluck('id')->all();

        return self::purge(array_values(array_filter($ids, fn (string $id) => ! Rooms::inUse($id))), Room::class);
    }

    /** Séances trashed before $cutoff without attendance, deleted for good. */
    public static function purgeSeances(CarbonImmutable $cutoff): int
    {
        $ids = Seance::onlyTrashed()->where('deleted_at', '<', $cutoff)->pluck('id')->all();

        return self::purge(array_values(array_filter($ids, fn (string $id) => ! Seances::hasAttendance($id))), Seance::class);
    }

    /**
     * Force-deletes each row in its own savepoint: a row still referenced
     * (a foreign key) stays in the trash, never stops the others.
     *
     * @param  list<string>  $ids
     * @param  class-string<Model>  $class
     */
    private static function purge(array $ids, string $class): int
    {
        $count = 0;
        foreach ($ids as $id) {
            try {
                DB::transaction(function () use ($class, $id): void {
                    // @phpstan-ignore staticMethod.notFound (SoftDeletes)
                    $class::withTrashed()->findOrFail($id)->forceDelete();
                });
                $count++;
            } catch (QueryException) {
                // Still referenced: kept.
            }
        }

        return $count;
    }

    /**
     * The trashed row $id of $class (409 when it is no longer in the trash).
     *
     * @template TModel of Model
     *
     * @param  class-string<TModel>  $class
     * @return TModel
     */
    private function trashed(string $class, string $id, bool $lock = false): Model
    {
        // @phpstan-ignore staticMethod.notFound (SoftDeletes)
        $row = $class::withTrashed()->when($lock, fn ($q) => $q->lockForUpdate())->findOrFail($id);
        if (! $row->trashed()) {
            throw new UserFacingHttpException(409, self::ALREADY);
        }
        TrashRetention::assertRestorable($row->getAttribute('deleted_at'));

        return $row;
    }

    private function requireSession(string $sessionId): void
    {
        $session = TrainingSession::withTrashed()->find($sessionId);
        if ($session !== null && $session->trashed()) {
            throw self::parent('la session', $session->label($this->trainings->find($session->training_id)?->title));
        }
        if ($session !== null && $session->isCancelled()) {
            throw new UserFacingHttpException(409, SessionWriter::CANCELLED);
        }
    }

    private function requireAccount(?string $organisationId, ?string $personId): void
    {
        if ($organisationId !== null) {
            $fiche = $this->fiches->organisationLabels([$organisationId])[$organisationId] ?? null;
            if ($fiche !== null && $fiche['trashed']) {
                throw self::parent('l\'entreprise', $fiche['label']);
            }
        }
        if ($personId !== null) {
            $fiche = $this->fiches->personLabels([$personId])[$personId] ?? null;
            if ($fiche !== null && $fiche['trashed']) {
                throw self::parent('la personne', $fiche['label']);
            }
        }
    }

    private static function parent(string $what, string $label): UserFacingHttpException
    {
        return new UserFacingHttpException(409, "Restaurez d'abord {$what} « {$label} » (Administration › Corbeille).");
    }
}
