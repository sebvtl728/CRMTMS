<?php

namespace App\Modules\Sessions\Archive;

use App\Exceptions\UserFacingHttpException;
use App\Modules\Core\Audit\AuditRecorder;
use App\Modules\Core\Tenancy\TenantStorage;
use App\Modules\Core\Users\User;
use App\Modules\Qualite\Public\Indicators;
use App\Modules\Sessions\Permissions;
use App\Modules\Sessions\Public\ArchiveFamily;
use App\Modules\Sessions\Public\ArchivePieces;
use App\Modules\Sessions\Sessions\TrainingSession;
use App\Modules\Sessions\SessionsVisibility;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * The archive of a session: the check of its pieces, the request of a ZIP,
 * its download by who asked for it, and its deletion.
 */
final class SessionArchives
{
    /** A request older than that is lost (worker stopped): asking again starts a new one. */
    private const LOST_AFTER_MINUTES = 30;

    public function __construct(private readonly AuditRecorder $audit) {}

    /** Whether the panel is on the page of the session: nothing to prove for a cancelled one. */
    public static function offered(TrainingSession $session, User $viewer): bool
    {
        return ! $session->isCancelled() && SessionsVisibility::allows($viewer, Permissions::ARCHIVE_EXPORT, $session);
    }

    /**
     * What the panel shows. Nothing is checked before the last day: most
     * pieces only exist from then on.
     *
     * @return array<string, mixed>
     */
    public function panel(TrainingSession $session, User $viewer): array
    {
        $open = self::open($session);

        return [
            'opens_on' => $open ? null : $session->ends_on->toDateString(),
            'families' => $open ? array_map(self::row(...), ArchivePieces::for($session->id, $viewer)) : [],
            'archive' => self::present(self::latest($session, $viewer)),
        ];
    }

    /** @return array<string, mixed> */
    private static function row(ArchiveFamily $f): array
    {
        return [
            'key' => $f->key,
            'title' => $f->title,
            'state' => $f->state,
            'state_label' => ArchiveFamily::STATES[$f->state],
            'text' => $f->text,
            'href' => in_array($f->state, [ArchiveFamily::MISSING, ArchiveFamily::PARTIAL], true) ? $f->href : null,
            'indicators' => array_map(Indicators::label(...), $f->indicators),
            // Files that leave only when asked for.
            'optional' => $f->sensitive && $f->files !== null,
        ];
    }

    /** @return array<string, mixed>|null */
    private static function present(?SessionArchive $a): ?array
    {
        return $a === null ? null : [
            'id' => $a->id,
            'status' => self::lost($a) ? SessionArchive::FAILED : $a->status,
            'with_proofs' => $a->with_proofs,
            'size' => $a->size,
            'made_at' => $a->updated_at?->toIso8601String(),
            'expires_at' => $a->expires_at->toIso8601String(),
        ];
    }

    private static function open(TrainingSession $session): bool
    {
        return $session->ends_on->toDateString() <= TrainingSession::today()->toDateString();
    }

    private static function lost(SessionArchive $a): bool
    {
        return $a->status === SessionArchive::PENDING && $a->created_at?->isBefore(CarbonImmutable::now()->subMinutes(self::LOST_AFTER_MINUTES));
    }

    private static function latest(TrainingSession $session, User $viewer): ?SessionArchive
    {
        return SessionArchive::query()->where('training_session_id', $session->id)->where('requested_by', $viewer->getKey())
            ->where('expires_at', '>', CarbonImmutable::now())->orderByDesc('created_at')->orderByDesc('id')->first();
    }

    public function request(TrainingSession $session, User $by, bool $withProofs): SessionArchive
    {
        if ($session->isCancelled()) {
            throw new UserFacingHttpException(409, 'Cette session est annulée : il n\'y a pas d\'archive à préparer.');
        }
        if (! self::open($session)) {
            throw new UserFacingHttpException(409, 'L\'archive se prépare à partir du dernier jour de la session, le '.$session->ends_on->format('d/m/Y').'.');
        }

        return DB::transaction(function () use ($session, $by, $withProofs): SessionArchive {
            // Two clicks: one archive.
            User::query()->whereKey($by->getKey())->lockForUpdate()->first();
            $current = self::latest($session, $by);
            if ($current !== null && $current->status === SessionArchive::PENDING && ! self::lost($current)) {
                return $current;
            }
            $archive = SessionArchive::query()->create([
                'training_session_id' => $session->id, 'requested_by' => $by->getKey(), 'status' => SessionArchive::PENDING,
                'with_proofs' => $withProofs, 'expires_at' => CarbonImmutable::now()->addDays(SessionArchive::KEPT_DAYS),
            ]);
            $this->audit->record('sessions.archive.requested', $session, [], ['with_proofs' => $withProofs], $by);
            BuildSessionArchive::dispatch($archive->id)->afterCommit();

            return $archive;
        });
    }

    /**
     * The path of the ZIP on the disk of the tenant, its sha256 checked.
     * Only for who asked for it: another person's rights may reach less.
     */
    public function download(TrainingSession $session, SessionArchive $archive, User $by): string
    {
        abort_unless($archive->training_session_id === $session->id && $archive->requested_by === $by->getKey()
            && $archive->status === SessionArchive::READY && $archive->expires_at->isFuture(), 404);
        $disk = Storage::disk(TenantStorage::DISK);
        $path = (string) $archive->path;
        if (! self::ownPath($path) || ! $disk->exists($path) || ! hash_equals((string) $archive->sha256, (string) hash_file('sha256', $disk->path($path)))) {
            throw new UserFacingHttpException(410, 'Cette archive est introuvable ou a été modifiée : préparez-en une nouvelle.');
        }
        $this->audit->record('sessions.archive.downloaded', $session, [], ['with_proofs' => $archive->with_proofs, 'size' => $archive->size], $by);

        return $path;
    }

    /** Deletes the older archives of the same request: only the last one stays. */
    public static function forgetOlder(SessionArchive $kept): void
    {
        self::delete(SessionArchive::query()->where('training_session_id', $kept->training_session_id)->where('requested_by', $kept->requested_by)
            ->whereKeyNot($kept->id)->where('created_at', '<=', $kept->created_at)->get());
    }

    /** @return int the expired archives deleted in the current organisme */
    public static function purge(): int
    {
        return self::delete(SessionArchive::query()->where('expires_at', '<=', CarbonImmutable::now())->get());
    }

    /**
     * The archives of these sessions hold the data of their trainees: gone
     * when one of them is anonymised.
     *
     * @param  list<string>  $sessionIds
     */
    public static function purgeOfSessions(array $sessionIds): void
    {
        self::delete(SessionArchive::query()->whereIn('training_session_id', $sessionIds)->get());
    }

    /** @param  Collection<int, SessionArchive>  $archives */
    private static function delete(Collection $archives): int
    {
        if ($archives->isEmpty()) {
            return 0;
        }
        SessionArchive::query()->whereKey($archives->pluck('id')->all())->delete();
        $paths = $archives->pluck('path')->filter(fn ($p) => is_string($p) && self::ownPath($p))->values()->all();
        DB::afterCommit(fn () => Storage::disk(TenantStorage::DISK)->delete($paths));

        return $archives->count();
    }

    private static function ownPath(string $path): bool
    {
        return str_starts_with($path, TenantStorage::path('exports', 'session-archives').'/') && ! str_contains($path, '..');
    }
}
