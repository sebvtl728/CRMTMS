<?php

namespace App\Modules\Crm\Trash;

use App\Exceptions\UserFacingHttpException;
use App\Modules\Core\Tenancy\TenantStorage;
use App\Modules\Core\Trash\TrashRetention;
use App\Modules\Crm\Activities\Activity;
use App\Modules\Crm\Affiliations\Affiliation;
use App\Modules\Crm\Opportunities\Opportunity;
use App\Modules\Crm\Organisations\Organisation;
use App\Modules\Crm\People\Person;
use App\Modules\Crm\Public\FicheLinks;
use App\Modules\Crm\Quotes\Quote;
use App\Modules\Crm\Timeline\Attachment;
use App\Modules\Crm\Timeline\Note;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * The single restore door of each CRM type (spec 2026-12-06 § 6.2): the
 * administrator's trash and the « Restaurer » buttons of the fiches go
 * through it. Each restore runs in a transaction on the locked row and
 * refuses, with a French message, what would leave the data inconsistent:
 * a parent still in the trash, a unique clash, a merged or anonymised fiche.
 */
final class CrmRestorer
{
    public const MERGED = 'Cette fiche a été fusionnée dans une autre : elle ne se restaure pas.';

    public const ANONYMISED = 'Cette personne a été anonymisée : elle ne se restaure pas.';

    public const LINK_CLASH = 'Un rattachement identique a été recréé entre-temps : supprimez-le puis restaurez.';

    public const FILE_GONE = 'Le fichier de cette pièce jointe a été effacé : elle ne se restaure pas.';

    public const ALREADY = 'Cet élément a déjà été restauré.';

    public const SIRET_CLASH = 'Une autre entreprise active a déjà ce SIRET : celle-ci ne peut pas être restaurée en double.';

    public const CLASH = 'Impossible de restaurer : cet élément entre en conflit avec une autre fiche active.';

    public function organisation(string $id): string
    {
        return $this->locked(Organisation::class, $id, function (Organisation $organisation): string {
            if ($organisation->merged_into_id !== null) {
                throw new UserFacingHttpException(409, self::MERGED);
            }
            $this->restoreLinks(fn () => $organisation->restore());

            return route('crm.organisations.show', $organisation->id);
        });
    }

    public function person(string $id): string
    {
        return $this->locked(Person::class, $id, function (Person $person): string {
            if ($person->merged_into_id !== null) {
                throw new UserFacingHttpException(409, self::MERGED);
            }
            if ($person->anonymised_at !== null) {
                throw new UserFacingHttpException(409, self::ANONYMISED);
            }
            $deletedAt = CarbonImmutable::parse($person->deleted_at);
            $this->restoreLinks(function () use ($person, $deletedAt): void {
                $person->restore();
                FicheLinks::personTrash($person->id, $deletedAt, false);
            });

            return route('crm.people.show', $person->id);
        });
    }

    public function affiliation(string $id): string
    {
        return $this->locked(Affiliation::class, $id, function (Affiliation $affiliation): string {
            $this->requireFiche('organisation', $affiliation->organisation_id);
            $this->requireFiche('person', $affiliation->person_id);
            $this->restoreLinks(fn () => $affiliation->restore());

            return route('crm.people.show', $affiliation->person_id);
        });
    }

    public function opportunity(string $id): string
    {
        return $this->locked(Opportunity::class, $id, function (Opportunity $opportunity): string {
            $this->requireAccount($opportunity->organisation_id, $opportunity->person_id);
            $opportunity->restore();

            return route('crm.opportunities.show', $opportunity->id);
        });
    }

    public function quote(string $id): string
    {
        return $this->locked(Quote::class, $id, function (Quote $quote): string {
            $this->requireOpportunity($quote->opportunity_id);
            $quote->restore();

            return route('crm.quotes.show', $quote->id);
        });
    }

    public function activity(string $id): string
    {
        return $this->locked(Activity::class, $id, function (Activity $activity): string {
            $this->requireAccount($activity->organisation_id, $activity->person_id);
            if ($activity->opportunity_id !== null) {
                $this->requireOpportunity($activity->opportunity_id);
            }
            $activity->restore();

            return route('crm.activities.show', $activity->id);
        });
    }

    public function note(string $id): string
    {
        return $this->locked(Note::class, $id, function (Note $note): string {
            $url = $this->requireNotable($note->notable_type, $note->notable_id);
            $note->restore();

            return $url;
        });
    }

    public function attachment(string $id): string
    {
        return $this->locked(Attachment::class, $id, function (Attachment $attachment): string {
            if ($attachment->file_deleted_at !== null) {
                throw new UserFacingHttpException(409, self::FILE_GONE);
            }
            $url = $this->requireNotable($attachment->notable_type, $attachment->notable_id);
            $attachment->restore();

            return $url;
        });
    }

    /** Notes trashed before $cutoff, deleted for good (a leaf: nothing references a note). */
    public static function purgeNotes(CarbonImmutable $cutoff): int
    {
        $count = 0;
        Note::onlyTrashed()->where('deleted_at', '<', $cutoff)->orderBy('id')->chunkById(200, function ($notes) use (&$count): void {
            foreach ($notes as $note) {
                $note->forceDelete();
                $count++;
            }
        });

        return $count;
    }

    /** Attachments trashed before $cutoff, deleted for good with their file. */
    public static function purgeAttachments(CarbonImmutable $cutoff): int
    {
        $disk = Storage::disk(TenantStorage::DISK);
        $count = 0;
        Attachment::onlyTrashed()->where('deleted_at', '<', $cutoff)->orderBy('id')->chunkById(200, function ($attachments) use ($disk, &$count): void {
            foreach ($attachments as $attachment) {
                if ($attachment->file_deleted_at === null && $attachment->path !== '') {
                    $disk->delete($attachment->path);
                }
                $attachment->forceDelete();
                $count++;
            }
        });

        return $count;
    }

    /**
     * Runs $restore in a transaction on the locked trashed row.
     *
     * @template TModel of Model
     *
     * @param  class-string<TModel>  $class
     * @param  callable(TModel): string  $restore
     */
    private function locked(string $class, string $id, callable $restore): string
    {
        return DB::transaction(function () use ($class, $id, $restore): string {
            /** @var TModel $row */
            // @phpstan-ignore staticMethod.notFound (SoftDeletes)
            $row = $class::withTrashed()->lockForUpdate()->findOrFail($id);
            // @phpstan-ignore method.notFound (SoftDeletes)
            if (! $row->trashed()) {
                throw new UserFacingHttpException(409, self::ALREADY);
            }
            TrashRetention::assertRestorable($row->getAttribute('deleted_at'));

            return $restore($row);
        });
    }

    /** A unique clash (a link re-created, a SIRET taken…) is a message, never an error 500. */
    private function restoreLinks(callable $restore): void
    {
        try {
            DB::transaction(fn () => $restore());
        } catch (UniqueConstraintViolationException $e) {
            throw new UserFacingHttpException(409, match (true) {
                str_contains($e->getMessage(), 'affiliations_active_unique') => self::LINK_CLASH,
                str_contains($e->getMessage(), 'organisations_siret_unique') => self::SIRET_CLASH,
                default => self::CLASH,
            });
        }
    }

    private function requireAccount(?string $organisationId, ?string $personId): void
    {
        if ($organisationId !== null) {
            $this->requireFiche('organisation', $organisationId);
        }
        if ($personId !== null) {
            $this->requireFiche('person', $personId);
        }
    }

    /** URL of the live fiche a note or attachment hangs on (refuses when it is trashed). */
    private function requireNotable(string $type, string $id): string
    {
        $kind = $type === (new Organisation)->getMorphClass() ? 'organisation' : 'person';
        $this->requireFiche($kind, $id);

        return route($kind === 'organisation' ? 'crm.organisations.show' : 'crm.people.show', $id);
    }

    /** @param 'organisation'|'person' $kind */
    private function requireFiche(string $kind, string $id): void
    {
        if ($kind === 'organisation') {
            $fiche = Organisation::withTrashed()->find($id);
            if ($fiche !== null && $fiche->trashed()) {
                throw self::parent('l\'entreprise', $fiche->name);
            }
        } else {
            $fiche = Person::withTrashed()->find($id);
            if ($fiche !== null && $fiche->trashed()) {
                throw self::parent('la personne', $fiche->fullName());
            }
        }
    }

    private function requireOpportunity(string $id): void
    {
        $opportunity = Opportunity::withTrashed()->find($id);
        if ($opportunity !== null && $opportunity->trashed()) {
            throw self::parent('l\'opportunité', $opportunity->title);
        }
    }

    public static function parent(string $what, string $label): UserFacingHttpException
    {
        return new UserFacingHttpException(409, "Restaurez d'abord {$what} « {$label} » (Administration › Corbeille).");
    }
}
