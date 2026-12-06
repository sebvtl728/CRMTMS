<?php

namespace App\Modules\Admissions\Trash;

use App\Exceptions\UserFacingHttpException;
use App\Modules\Admissions\Candidatures\Candidature;
use App\Modules\Admissions\InfoMeetings\InfoMeeting;
use App\Modules\Admissions\OnlineTests\OnlineTest;
use App\Modules\Core\Audit\AuditLog;
use App\Modules\Core\Trash\TrashRetention;
use App\Modules\Crm\Public\Fiches;
use App\Modules\Sessions\Public\Admission;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * The single restore door of the Admissions types (spec 2026-12-06 § 6.2):
 * the administrator's trash and the « Restaurer » button of a candidature
 * go through it.
 */
final class AdmissionsRestorer
{
    public const ALREADY = 'Cet élément a déjà été restauré.';

    public const ANONYMISED = 'La personne de cette candidature a été anonymisée : elle ne se restaure pas.';

    public const DOSSIER_MOVED_ON = 'La candidature de ce dossier a été rattachée à un autre dossier entre-temps.';

    public function __construct(private readonly Fiches $fiches) {}

    public function candidature(string $id): string
    {
        return DB::transaction(function () use ($id): string {
            $candidature = Candidature::withTrashed()->lockForUpdate()->findOrFail($id);
            if (! $candidature->trashed()) {
                throw new UserFacingHttpException(409, self::ALREADY);
            }
            TrashRetention::assertRestorable($candidature->getAttribute('deleted_at'));
            if ($this->fiches->anonymisedIds([$candidature->person_id]) !== []) {
                throw new UserFacingHttpException(409, self::ANONYMISED);
            }
            $person = $this->fiches->personLabels([$candidature->person_id])[$candidature->person_id] ?? null;
            if ($person !== null && $person['trashed']) {
                throw new UserFacingHttpException(409, "Restaurez d'abord la personne « {$person['label']} » (Administration › Corbeille).");
            }
            $candidature->restore();

            return route('admissions.candidatures.show', $candidature->id);
        });
    }

    public function infoMeeting(string $id): string
    {
        DB::transaction(function () use ($id): void {
            $meeting = InfoMeeting::withTrashed()->lockForUpdate()->findOrFail($id);
            if (! $meeting->trashed()) {
                throw new UserFacingHttpException(409, self::ALREADY);
            }
            TrashRetention::assertRestorable($meeting->getAttribute('deleted_at'));
            $meeting->restore();
        });

        return route('admissions.info-meetings.show', $id);
    }

    public function onlineTest(string $id): string
    {
        DB::transaction(function () use ($id): void {
            $test = OnlineTest::withTrashed()->lockForUpdate()->findOrFail($id);
            if (! $test->trashed()) {
                throw new UserFacingHttpException(409, self::ALREADY);
            }
            TrashRetention::assertRestorable($test->getAttribute('deleted_at'));
            $test->restore();
        });

        return route('admissions.online-tests.edit', $id);
    }

    /**
     * Sessions\Public\DossierRestoreGuards: a trashed dossier whose
     * candidature now points to another live dossier stays in the trash
     * (one live dossier per candidature). The candidature is found by the
     * journal of its dossier_id, overwritten when the new dossier was made.
     */
    public static function dossierRefusal(string $dossierId): ?string
    {
        $ids = AuditLog::query()->where('auditable_type', (new Candidature)->getMorphClass())
            ->where('old_values->dossier_id', $dossierId)->pluck('auditable_id')->all();
        $ids[] = Candidature::withTrashed()->where('dossier_id', $dossierId)->value('id');
        foreach (Candidature::withTrashed()->whereKey(array_filter($ids))->get() as $candidature) {
            if ($candidature->dossier_id !== null && $candidature->dossier_id !== $dossierId
                && Admission::dossierState($candidature->dossier_id) === 'live') {
                return self::DOSSIER_MOVED_ON;
            }
        }

        return null;
    }

    /** Online tests trashed before $cutoff that no sending nor attempt references, deleted for good. */
    public static function purgeOnlineTests(CarbonImmutable $cutoff): int
    {
        $count = 0;
        foreach (OnlineTest::onlyTrashed()->where('deleted_at', '<', $cutoff)->pluck('id') as $id) {
            try {
                // Its own savepoint: a version still referenced (foreign key) keeps the test.
                DB::transaction(fn () => OnlineTest::withTrashed()->findOrFail($id)->forceDelete());
                $count++;
            } catch (QueryException) {
                // Still referenced: kept.
            }
        }

        return $count;
    }
}
