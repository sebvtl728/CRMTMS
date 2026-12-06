<?php

namespace App\Modules\Core\Backups;

use Carbon\CarbonImmutable;
use Throwable;

/**
 * NAS copy and export asked from « Administration › Sauvegardes », carried out by the host
 * (`ops/nas-apply.sh`, `ops/export-apply.sh`) through files in `storage/ops`, like the backup
 * request of BackupStatus. The application only ever holds passwords encrypted in the browser with
 * the host's public key (`request-key.pem`): it can neither read nor log them.
 */
final class OpsRequests
{
    /** A NAS operation still running after this: the host stopped without a result. */
    public const RUNNING_STALE_MINUTES = 15;

    /** An export (backup, copy, full check, archive) may take hours on a large base. */
    public const EXPORT_RUNNING_STALE_MINUTES = 6 * 60;

    /** RSA 3072 block, base64 decoded. */
    public const CIPHER_BYTES = 384;

    public const ERROR_NOT_READY = "Impossible : le serveur n'est pas prêt (mettez-le à jour avec « sudo /opt/tms/ops/update.sh »).";

    public const ERROR_BUSY = 'Une opération est déjà en cours sur le serveur : attendez son résultat.';

    public const ERROR_GONE = "L'export n'est plus disponible : préparez-en un nouveau.";

    public const NO_ANSWER = "Échec : le serveur n'a pas répondu. Vous pouvez recommencer.";

    /** Public key the browser encrypts with, null before the host was updated. */
    public static function publicKey(): ?string
    {
        $path = BackupStatus::directory().'/request-key.pem';
        if (! is_file($path) || is_link($path)) {
            return null;
        }
        $pem = @file_get_contents($path, length: 4096);

        return is_string($pem) && str_starts_with($pem, '-----BEGIN PUBLIC KEY-----') ? $pem : null;
    }

    /** @param array{host: string, port: int, user: string, folder: string, password_encrypted: string, accept_new_host_key: bool} $fields */
    public static function writeNas(array $fields, string $userId): bool
    {
        return self::write('nas-request.json', ['action' => 'connect', ...self::stamp($userId), ...$fields]);
    }

    public static function writeNasDisconnect(string $userId): bool
    {
        return self::write('nas-request.json', ['action' => 'disconnect', ...self::stamp($userId)]);
    }

    public static function writeExport(string $passwordEncrypted, string $userId): bool
    {
        return self::write('export-request.json', [...self::stamp($userId), 'password_encrypted' => $passwordEncrypted]);
    }

    /** A request written less than 10 minutes ago, not yet taken by the host. */
    public static function pending(string $name): bool
    {
        $path = BackupStatus::directory().'/'.$name;
        clearstatcache(true, $path);
        $written = is_file($path) ? @filemtime($path) : false;

        return $written !== false && CarbonImmutable::now()->getTimestamp() - $written < BackupStatus::REQUEST_STALE_MINUTES * 60;
    }

    /**
     * Last NAS operation, null without one.
     *
     * @return array{state: string, action: ?string, message: ?string, finished_at: ?string, host: ?string, folder: ?string, fingerprint: ?string, fingerprint_changed: bool}|null
     */
    public static function nasStatus(): ?array
    {
        $data = self::status('nas-status.json', self::RUNNING_STALE_MINUTES);

        return $data === null ? null : [
            'state' => $data['state'],
            'action' => self::string($data, 'action'),
            'message' => $data['message'],
            'finished_at' => $data['finished_at'],
            'host' => self::string($data, 'host'),
            'folder' => self::string($data, 'folder'),
            'fingerprint' => self::string($data, 'fingerprint'),
            'fingerprint_changed' => ($data['fingerprint_changed'] ?? false) === true,
        ];
    }

    /**
     * Last export, null without one.
     *
     * @return array{state: string, message: ?string, finished_at: ?string, requested_by_id: ?string, file: ?string, size_bytes: ?int, sha256: ?string, expires_epoch: ?int}|null
     */
    public static function exportStatus(): ?array
    {
        $data = self::status('export-status.json', self::EXPORT_RUNNING_STALE_MINUTES);

        return $data === null ? null : [
            'state' => $data['state'],
            'message' => $data['message'],
            'finished_at' => $data['finished_at'],
            'requested_by_id' => self::string($data, 'requested_by_id'),
            'file' => self::string($data, 'file'),
            'size_bytes' => is_int($data['size_bytes'] ?? null) ? $data['size_bytes'] : null,
            'sha256' => self::string($data, 'sha256'),
            'expires_epoch' => is_int($data['expires_epoch'] ?? null) ? $data['expires_epoch'] : null,
        ];
    }

    /**
     * The operation is waiting or running: a new request must wait.
     *
     * @param  array{state: string}|null  $status
     */
    public static function busy(string $request, ?array $status): bool
    {
        return self::pending($request) || ($status['state'] ?? null) === 'running';
    }

    /**
     * Path of the ready export: present, not expired, same size, and same SHA-256 as written by the
     * host when $checksum (download only: hashing gigabytes on every page view is not affordable).
     *
     * @param  array{state: string, file: ?string, sha256: ?string, size_bytes: ?int, expires_epoch: ?int}|null  $status
     */
    public static function exportFile(?array $status = null, bool $checksum = true): ?string
    {
        $status ??= self::exportStatus();
        $name = $status['file'] ?? null;
        if (($status['state'] ?? null) !== 'done' || ! is_string($name) || basename($name) !== $name || $name === '' || $name[0] === '.'
            || ($status['expires_epoch'] ?? 0) <= CarbonImmutable::now()->getTimestamp() || ! is_string($status['sha256'] ?? null)) {
            return null;
        }
        $path = BackupStatus::directory().'/exports/'.$name;
        clearstatcache(true, $path);
        if (! is_file($path) || is_link($path) || @filesize($path) !== $status['size_bytes']
            || ($checksum && @hash_file('sha256', $path) !== $status['sha256'])) {
            return null;
        }

        return $path;
    }

    /** @return array{requested_at: string, requested_by_id: string} */
    private static function stamp(string $userId): array
    {
        return ['requested_at' => CarbonImmutable::now()->toIso8601String(), 'requested_by_id' => $userId];
    }

    /**
     * Atomic write, as BackupStatus::writeRequest; false when the folder is missing or not writable.
     *
     * @param  array<string, mixed>  $payload
     */
    private static function write(string $name, array $payload): bool
    {
        $dir = BackupStatus::directory();
        if (! is_dir($dir) || ! is_writable($dir) || is_link($dir)) {
            return false;
        }
        $temporary = tempnam($dir, '.request-');
        if ($temporary === false) {
            return false;
        }
        if (file_put_contents($temporary, json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES)) === false) {
            @unlink($temporary);

            return false;
        }
        @chmod($temporary, 0660);
        if (! @rename($temporary, $dir.'/'.$name)) {
            @unlink($temporary);

            return false;
        }

        return true;
    }

    /**
     * A status file with a known state; « running » older than 15 minutes is read as failed.
     *
     * @return array<string, mixed>|null
     */
    private static function status(string $name, int $staleMinutes): ?array
    {
        $path = BackupStatus::directory().'/'.$name;
        if (! is_file($path) || is_link($path)) {
            return null;
        }
        try {
            $data = json_decode((string) @file_get_contents($path, length: 65536), true, 8, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            return null;
        }
        if (! is_array($data) || ! in_array($data['state'] ?? null, ['running', 'done', 'failed'], true)) {
            return null;
        }
        $data['message'] = is_string($data['message'] ?? null) ? mb_substr($data['message'], 0, BackupStatus::ERROR_MAX_LENGTH) : null;
        $data['finished_at'] = self::string($data, 'finished_at');
        if ($data['state'] === 'running') {
            $started = self::date(self::string($data, 'started_at'));
            if ($started === null || $started->lt(CarbonImmutable::now()->subMinutes($staleMinutes))) {
                $data['state'] = 'failed';
                $data['message'] = self::NO_ANSWER;
            }
        }

        return $data;
    }

    /** @param array<string, mixed> $data */
    private static function string(array $data, string $key): ?string
    {
        return is_string($data[$key] ?? null) && $data[$key] !== '' ? $data[$key] : null;
    }

    private static function date(?string $value): ?CarbonImmutable
    {
        try {
            return $value === null ? null : CarbonImmutable::parse($value);
        } catch (Throwable) {
            return null;
        }
    }
}
