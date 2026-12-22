<?php

namespace App\Modules\Sessions\Archive;

use App\Modules\Core\Tenancy\TenantAwareJob;
use App\Modules\Core\Tenancy\TenantStorage;
use App\Modules\Core\Users\User;
use App\Modules\Sessions\Sessions\TrainingSession;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

/**
 * Builds the archive of a session in the background (the page polls it): a
 * large session means dozens of PDFs. A failure is written on the archive.
 */
class BuildSessionArchive implements ShouldQueue
{
    use Dispatchable, Queueable, TenantAwareJob;

    public int $tries = 1;

    public int $timeout = 900;

    public function __construct(public string $archiveId)
    {
        $this->captureTenant();
        // Horizon runs the other jobs for 60 s at most: the long ones have their own queue (config/horizon.php).
        if (config('queue.default') === 'redis') {
            $this->onConnection('redis-long')->onQueue('imports');
        }
    }

    public function handle(SessionArchiveBuilder $builder): void
    {
        $archive = SessionArchive::query()->find($this->archiveId);
        if ($archive === null || $archive->status !== SessionArchive::PENDING) {
            return;
        }
        $zip = null;
        $path = null;
        try {
            $session = TrainingSession::query()->findOrFail($archive->training_session_id);
            $user = User::query()->findOrFail($archive->requested_by);
            // Withdrawn since the request: nothing is built.
            if (! SessionArchives::offered($session, $user)) {
                $archive->update(['status' => SessionArchive::FAILED]);

                return;
            }
            $zip = $builder->build($session, $user, $archive->with_proofs);
            $path = TenantStorage::path('exports', 'session-archives/'.$archive->id.'.zip');
            $stream = fopen($zip, 'rb');
            if ($stream === false || ! Storage::disk(TenantStorage::DISK)->put($path, $stream)) {
                throw new RuntimeException('Archive not stored.');
            }
            // Still wanted: an anonymisation may have deleted it meanwhile.
            $kept = SessionArchive::query()->whereKey($archive->id)->where('status', SessionArchive::PENDING)->update([
                'status' => SessionArchive::READY, 'path' => $path, 'sha256' => hash_file('sha256', $zip), 'size' => filesize($zip), 'updated_at' => now(),
            ]);
            if ($kept === 0) {
                Storage::disk(TenantStorage::DISK)->delete($path);

                return;
            }
            SessionArchives::forgetOlder($archive);
        } catch (Throwable $e) {
            Log::error('Archive de session interrompue', ['archive_id' => $archive->id, 'exception' => $e::class]);
            if ($path !== null) {
                Storage::disk(TenantStorage::DISK)->delete($path);
            }
            SessionArchive::query()->whereKey($archive->id)->where('status', SessionArchive::PENDING)->update(['status' => SessionArchive::FAILED, 'updated_at' => now()]);
        } finally {
            if ($zip !== null) {
                @unlink($zip);
            }
        }
    }
}
