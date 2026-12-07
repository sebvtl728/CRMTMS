<?php

namespace App\Modules\Core\Backups;

use App\Exceptions\UserFacingHttpException;
use App\Http\Controllers\Controller;
use App\Modules\Core\Audit\AuditRecorder;
use App\Modules\Core\Users\User;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * « Administration › Sauvegardes » (settings.manage, self-hosted install only): state written by the
 * host, on-demand backup request picked up by the host.
 */
class BackupController extends Controller
{
    public function __construct(private readonly AuditRecorder $audit) {}

    public function show(Request $request): Response
    {
        $this->ensureSingleMode();
        $status = BackupStatus::read();

        return Inertia::render('admin/backups', [
            'last' => $status === null ? null : [
                'finished_at' => $status['finished_at']->toIso8601String(),
                'success' => $status['success'],
                'error' => $status['error'],
                'version' => $status['version'],
                'size' => $status['size_bytes'] === null ? null : self::size($status['size_bytes']),
                'snapshot' => $status['snapshot_id'] === null ? null : substr($status['snapshot_id'], 0, 8),
                'remote' => [
                    ...$status['remote'],
                    'last_success_at' => $status['remote']['last_success_at']?->toIso8601String(),
                ],
            ],
            'stale' => BackupStatus::stale($status),
            'snapshots' => array_map(fn (array $s) => [
                'id' => substr($s['id'], 0, 8),
                'time' => $s['time']->toIso8601String(),
                'tags' => $s['tags'],
            ], $status['snapshots'] ?? []),
            'running' => BackupStatus::running(),
            'pending' => BackupStatus::requestPending(),
            'request_stale' => BackupStatus::requestStale(),
            'status' => $request->session()->get('status'),
            'request_key' => OpsRequests::publicKey(),
            'password_confirmed' => time() - (int) $request->session()->get('auth.password_confirmed_at', 0) < (int) config('auth.password_timeout', 10800),
            'remote_failed' => $status !== null && $status['remote']['configured'] && $status['remote']['success'] === false,
            'nas' => $this->nasProps(),
            'export' => $this->exportProps($request),
        ]);
    }

    /** « Brancher le NAS »: the request carried out by ops/nas-apply.sh. */
    public function nas(Request $request): RedirectResponse
    {
        $this->ensureSingleMode();
        $request->merge(['host' => self::host((string) $request->input('host', ''))]);
        $data = $request->validate([
            'host' => ['required', 'string', 'max:253', 'regex:/^[A-Za-z0-9._-]+$/'],
            'port' => ['required', 'integer', 'between:1,65535'],
            'user' => ['required', 'string', 'max:64', 'regex:/^[A-Za-z0-9._-]+$/'],
            'folder' => ['required', 'string', 'max:128', 'regex:/^[A-Za-z0-9._-]+$/'],
            'password_encrypted' => ['required', 'string', self::cipherRule()],
            'accept_new_host_key' => ['boolean'],
        ], [], ['host' => 'adresse du NAS', 'user' => 'utilisateur', 'folder' => 'dossier', 'password_encrypted' => 'mot de passe']);
        $this->ensureReady(fn () => $this->ensureIdle('nas-request.json', OpsRequests::nasStatus()));

        $fields = [
            'host' => $data['host'],
            'port' => (int) $data['port'],
            'user' => $data['user'],
            'folder' => $data['folder'],
            'password_encrypted' => $data['password_encrypted'],
            'accept_new_host_key' => (bool) ($data['accept_new_host_key'] ?? false),
        ];
        if (! OpsRequests::writeNas($fields, (string) $request->user()?->getKey())) {
            return $this->notReady();
        }
        $this->audit->record('backup.nas.requested', new: ['host' => $data['host'], 'folder' => $data['folder']]);

        return to_route('admin.backups.show')->with('status', 'Branchement demandé : le serveur le fait dans un instant.');
    }

    /** « Arrêter la copie sur le NAS ». */
    public function nasDisconnect(Request $request): RedirectResponse
    {
        $this->ensureSingleMode();
        $this->ensureReady(fn () => $this->ensureIdle('nas-request.json', OpsRequests::nasStatus()));
        if (! OpsRequests::writeNasDisconnect((string) $request->user()?->getKey())) {
            return $this->notReady();
        }
        $this->audit->record('backup.nas.disconnect_requested');

        return to_route('admin.backups.show')->with('status', 'Arrêt de la copie demandé : le serveur le fait dans un instant.');
    }

    /** « Préparer l'export »: the request carried out by ops/export-apply.sh. */
    public function export(Request $request): RedirectResponse
    {
        $this->ensureSingleMode();
        $data = $request->validate(['password_encrypted' => ['required', 'string', self::cipherRule()]], [], ['password_encrypted' => 'mot de passe']);
        $this->ensureReady(fn () => $this->ensureIdle('export-request.json', OpsRequests::exportStatus()));
        if (! OpsRequests::writeExport($data['password_encrypted'], (string) $request->user()?->getKey())) {
            return $this->notReady();
        }
        $this->audit->record('backup.export.requested');

        return to_route('admin.backups.show')->with('status', 'Export demandé : le serveur le prépare, cela peut prendre plusieurs minutes.');
    }

    /** The export, to the user who asked for it only. */
    public function download(Request $request): BinaryFileResponse
    {
        $this->ensureSingleMode();
        $status = OpsRequests::exportStatus();
        if ($status !== null && $status['requested_by_id'] !== null && $status['requested_by_id'] !== (string) $request->user()?->getKey()) {
            throw new UserFacingHttpException(403, "Seul l'administrateur qui a préparé cet export peut le télécharger.");
        }
        $path = OpsRequests::exportFile($status);
        if ($path === null || $status === null || $status['requested_by_id'] === null) {
            throw new UserFacingHttpException(410, OpsRequests::ERROR_GONE);
        }
        $this->audit->record('backup.export.downloaded');

        return response()->download($path, basename($path), ['Content-Type' => 'application/x-tar']);
    }

    /** @return array<string, mixed>|null */
    private function nasProps(): ?array
    {
        $status = OpsRequests::nasStatus();
        $pending = OpsRequests::pending('nas-request.json');
        if ($status === null && ! $pending) {
            return null;
        }

        return [
            'state' => $pending ? 'pending' : $status['state'],
            'action' => $status['action'] ?? null,
            'message' => $pending ? null : ($status['message'] ?? null),
            'finished_at' => $status['finished_at'] ?? null,
            'host' => $status['host'] ?? null,
            'folder' => $status['folder'] ?? null,
            'fingerprint' => $status['fingerprint'] ?? null,
            'fingerprint_changed' => ! $pending && $status['fingerprint_changed'],
            'pending' => $pending,
        ];
    }

    /** @return array<string, mixed>|null */
    private function exportProps(Request $request): ?array
    {
        $status = OpsRequests::exportStatus();
        $pending = OpsRequests::pending('export-request.json');
        if ($status === null && ! $pending) {
            return null;
        }
        $ready = $status !== null && OpsRequests::exportFile($status, checksum: false) !== null;
        if (! $pending && $status['state'] === 'done' && ! $ready) {
            return null;
        }
        $by = $status['requested_by_id'] ?? null;

        return [
            'state' => $pending ? 'pending' : $status['state'],
            'message' => $pending ? null : ($status['message'] ?? null),
            'size' => $ready && $status['size_bytes'] !== null ? self::size($status['size_bytes']) : null,
            'expires_at' => $ready && $status['expires_epoch'] !== null ? CarbonImmutable::createFromTimestamp($status['expires_epoch'])->toIso8601String() : null,
            'mine' => $by !== null && $by === (string) $request->user()?->getKey(),
            'requested_by' => $by === null ? null : User::query()->whereKey($by)->value('name'),
            'pending' => $pending,
        ];
    }

    /** Same cleaning as nas_parse_host (ops/nas-lib.sh). */
    private static function host(string $value): string
    {
        $host = (string) preg_replace('/\s+/', '', $value);
        $host = (string) preg_replace('#^(sftp|ssh)://#', '', $host);

        return rtrim($host, '/');
    }

    /** Base64 of one RSA 3072 block: anything else is not what the browser sends. */
    private static function cipherRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) {
            $raw = is_string($value) ? base64_decode($value, true) : false;
            if ($raw === false || strlen($raw) !== OpsRequests::CIPHER_BYTES) {
                $fail("Le :attribute n'a pas pu être protégé : rechargez la page et recommencez.");
            }
        };
    }

    /** Runs the check only when the host is ready (request key present). */
    private function ensureReady(Closure $then): void
    {
        if (OpsRequests::publicKey() === null) {
            throw new HttpResponseException($this->notReady());
        }
        $then();
    }

    /** @param array{state: string}|null $status */
    private function ensureIdle(string $request, ?array $status): void
    {
        if (OpsRequests::busy($request, $status)) {
            throw new UserFacingHttpException(409, OpsRequests::ERROR_BUSY);
        }
    }

    private function notReady(): RedirectResponse
    {
        return to_route('admin.backups.show')->withErrors(['request' => OpsRequests::ERROR_NOT_READY]);
    }

    public function request(Request $request): RedirectResponse
    {
        $this->ensureSingleMode();
        if (BackupStatus::running() || BackupStatus::requestPending()) {
            return to_route('admin.backups.show')->with('status', 'Une sauvegarde est déjà demandée.');
        }

        $user = $request->user();
        if (! BackupStatus::writeRequest((string) $user?->getKey())) {
            return to_route('admin.backups.show')->withErrors(['request' => BackupStatus::ERROR_NOT_READY]);
        }
        $this->audit->record('backup.requested');

        return to_route('admin.backups.show')->with('status', 'Sauvegarde demandée : le serveur la lance dans un instant.');
    }

    private function ensureSingleMode(): void
    {
        abort_if(config('tms.mode') === 'multi', 404);
    }

    /** Human-readable French size (Mo / Go). */
    public static function size(int $bytes): string
    {
        $format = fn (float $v) => rtrim(rtrim(number_format($v, 1, ',', "\u{202F}"), '0'), ',');

        return match (true) {
            $bytes >= 1024 ** 3 => $format($bytes / 1024 ** 3).' Go',
            $bytes >= 1024 ** 2 => $format($bytes / 1024 ** 2).' Mo',
            $bytes >= 1024 => $format($bytes / 1024).' Ko',
            default => $bytes.' octets',
        };
    }
}
